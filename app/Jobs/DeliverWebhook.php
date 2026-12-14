<?php

namespace App\Jobs;

use App\Domain\Shared\Backoff;
use App\Domain\Webhooks\Signer;
use App\Models\OutboxMessage;
use App\Models\WebhookDelivery;
use App\Support\CircuitBreaker;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Signed POST to the customer's endpoint. Retries with jittered backoff for about
 * a day; a host that keeps failing trips a breaker so it cannot fill the queue.
 * After the last try the job lands in failed_jobs (the DLQ) and can be replayed.
 */
class DeliverWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 10;

    public int $timeout = 20;

    public function __construct(public int $deliveryId)
    {
        $this->onQueue('webhooks');
    }

    public function backoff(): int
    {
        return Backoff::seconds($this->attempts(), 10, 3 * 3600);
    }

    public function handle(Signer $signer): void
    {
        $delivery = WebhookDelivery::query()->with('customer')->findOrFail($this->deliveryId);
        if ($delivery->status === 'delivered') {
            return;
        }
        $customer = $delivery->customer;
        if ($customer->webhook_url === null || $customer->webhook_secret === null) {
            $delivery->update(['status' => 'dead', 'last_error' => 'No endpoint configured']);

            return;
        }

        $breaker = new CircuitBreaker('webhook:'.parse_url($customer->webhook_url, PHP_URL_HOST), threshold: 5, coolOffSeconds: 120);
        if ($breaker->isOpen()) {
            $this->release($breaker->retryAfter());

            return;
        }

        $message = OutboxMessage::query()->findOrFail($delivery->outbox_id);
        $body = (string) json_encode(['type' => $message->type, 'timestamp' => $message->created_at->toIso8601String(), 'data' => $message->payload], JSON_UNESCAPED_SLASHES);
        $ts = now()->getTimestamp();

        $delivery->increment('attempts');

        try {
            $response = Http::connectTimeout(3)->timeout(10)
                ->withHeaders([
                    'webhook-id' => $message->id,
                    'webhook-timestamp' => (string) $ts,
                    'webhook-signature' => $signer->sign($customer->webhook_secret, $message->id, $ts, $body),
                    'content-type' => 'application/json',
                    'user-agent' => 'WholesaleOrders-Webhooks/1',
                ])
                ->withBody($body, 'application/json')
                ->post($customer->webhook_url);
        } catch (ConnectionException $e) {
            $breaker->failure();
            $delivery->update(['status' => 'failed', 'last_error' => mb_substr($e->getMessage(), 0, 500)]);
            throw $e;
        }

        $delivery->last_http_status = $response->status();

        if ($response->successful()) {
            $breaker->success();
            $delivery->forceFill(['status' => 'delivered', 'delivered_at' => now(), 'last_error' => null])->save();

            return;
        }

        // 4xx other than 408/429 means the receiver rejects this message: stop retrying.
        if ($response->clientError() && ! in_array($response->status(), [408, 429], true)) {
            $delivery->forceFill(['status' => 'dead', 'last_error' => 'Rejected with '.$response->status()])->save();
            $this->fail(new \RuntimeException("Webhook rejected with {$response->status()}"));

            return;
        }

        $breaker->failure();
        $delivery->forceFill(['status' => 'failed', 'last_error' => 'HTTP '.$response->status()])->save();
        throw new \RuntimeException("Webhook endpoint returned {$response->status()}");
    }

    public function failed(?Throwable $e): void
    {
        WebhookDelivery::query()->whereKey($this->deliveryId)->where('status', '!=', 'delivered')
            ->update(['status' => 'dead', 'updated_at' => now()]);
        Log::warning('webhook.dead', ['delivery_id' => $this->deliveryId, 'error' => $e?->getMessage()]);
    }
}
