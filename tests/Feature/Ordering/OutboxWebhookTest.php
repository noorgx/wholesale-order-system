<?php

use App\Application\Ordering\PlaceOrder;
use App\Application\Ordering\PlaceOrderData;
use App\Application\Ordering\PlaceOrderLine;
use App\Application\Outbox\OutboxRouter;
use App\Domain\Webhooks\Signer;
use App\Jobs\DeliverWebhook;
use App\Jobs\RelayOutboxMessage;
use App\Mail\OrderPlacedMail;
use App\Models\OutboxMessage;
use App\Models\WebhookDelivery;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->w = world();
    $this->secret = 'whsec_'.base64_encode(str_repeat('k', 32));
    $this->w->customer->update(['webhook_url' => 'https://erp.example.com/hooks', 'webhook_secret' => $this->secret]);
    $this->place = fn () => app(PlaceOrder::class)->handle(new PlaceOrderData($this->w->customer->id, $this->w->buyer->id, [new PlaceOrderLine('BOLT-1', 2)]));
});

it('relays order.placed to mail and a signed webhook', function () {
    Mail::fake();
    Http::fake(['erp.example.com/*' => Http::response('', 204)]);

    ($this->place)();

    Mail::assertQueued(OrderPlacedMail::class);
    Http::assertSent(function (Request $r) {
        $ok = (new Signer)->verify($this->secret, $r->header('webhook-id')[0], (int) $r->header('webhook-timestamp')[0], $r->body(), $r->header('webhook-signature')[0], time());

        return $ok && $r['type'] === 'order.placed' && $r['data']['lines'][0]['sku'] === 'BOLT-1';
    });
    expect(WebhookDelivery::query()->first()->status)->toBe('delivered')
        ->and(OutboxMessage::query()->whereNull('dispatched_at')->count())->toBe(0);
});

it('does not deliver twice when the relay runs again', function () {
    Http::fake(['*' => Http::response('', 200)]);
    ($this->place)();
    $id = OutboxMessage::query()->where('type', 'order.placed')->value('id');

    OutboxMessage::query()->whereKey($id)->update(['dispatched_at' => null]);
    (new RelayOutboxMessage($id))->handle(app(OutboxRouter::class));

    Http::assertSentCount(1);
    expect(WebhookDelivery::query()->count())->toBe(1);
});

function relayAll(): void
{
    foreach (OutboxMessage::query()->whereNull('dispatched_at')->pluck('id') as $id) {
        (new RelayOutboxMessage($id))->handle(app(OutboxRouter::class));
    }
}

it('retries on 5xx and gives up on 4xx', function () {
    Queue::fake();
    ($this->place)();
    relayAll();
    $delivery = WebhookDelivery::query()->firstOrFail();

    // Stubs stack in Http::fake, so one sequence: first call 503, second 400.
    Http::fake(['*' => Http::sequence()->push('down', 503)->push('bad', 400)]);
    expect(fn () => (new DeliverWebhook($delivery->id))->handle(new Signer))->toThrow(RuntimeException::class);
    expect($delivery->refresh()->status)->toBe('failed')->and($delivery->last_http_status)->toBe(503);

    $job = (new DeliverWebhook($delivery->id))->withFakeQueueInteractions();
    $job->handle(new Signer);
    $job->assertFailed();
    expect($delivery->refresh()->status)->toBe('dead');
});

it('opens the breaker after repeated failures and stops calling the host', function () {
    Queue::fake();
    ($this->place)();
    relayAll();
    $delivery = WebhookDelivery::query()->firstOrFail();
    Http::fake(['*' => Http::response('', 500)]);

    for ($i = 0; $i < 5; $i++) {
        try {
            (new DeliverWebhook($delivery->id))->handle(new Signer);
        } catch (RuntimeException) {
        }
    }
    Http::assertSentCount(5);

    $job = (new DeliverWebhook($delivery->id))->withFakeQueueInteractions();
    $job->handle(new Signer);
    $job->assertReleased();
    Http::assertSentCount(5);
    expect(Cache::has('breaker:webhook:erp.example.com:open'))->toBeTrue();
});

it('sweeps outbox messages the after-commit dispatch missed', function () {
    Queue::fake();
    ($this->place)();
    OutboxMessage::query()->update(['created_at' => now()->subMinute()]);

    $this->artisan('outbox:relay')->assertSuccessful();

    Queue::assertPushed(RelayOutboxMessage::class, 2); // once after commit, once by the sweep
});
