<?php

declare(strict_types=1);

namespace App\Application\Outbox;

use App\Jobs\DeliverWebhook;
use App\Jobs\GenerateInvoicePdf;
use App\Mail\OrderPlacedMail;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OutboxMessage;
use App\Models\WebhookDelivery;
use Illuminate\Support\Facades\Mail;

final class OutboxRouter
{
    /** Events a customer can receive by webhook. */
    public const WEBHOOK_EVENTS = [
        'order.placed', 'order.confirmed', 'order.picking', 'order.shipped', 'order.cancelled', 'order.completed',
        'invoice.issued', 'invoice.paid',
    ];

    public function route(OutboxMessage $message): void
    {
        match ($message->type) {
            'order.placed' => $this->orderPlaced($message),
            'invoice.issued' => GenerateInvoicePdf::dispatch($message->aggregate_id),
            default => null,
        };

        if (in_array($message->type, self::WEBHOOK_EVENTS, true)) {
            $this->fanOutWebhook($message);
        }
    }

    private function orderPlaced(OutboxMessage $message): void
    {
        $order = Order::query()->with('customer', 'lines')->find($message->aggregate_id);
        if ($order !== null) {
            Mail::to($order->customer->email)->queue(new OrderPlacedMail($order));
        }
    }

    private function fanOutWebhook(OutboxMessage $message): void
    {
        $customerId = (int) ($message->payload['customer_id'] ?? 0);
        $customer = Customer::query()->find($customerId);
        if ($customer === null || $customer->webhook_url === null) {
            return;
        }

        // Unique (outbox_id, customer_id): a replayed relay creates no second delivery.
        $delivery = WebhookDelivery::query()->firstOrCreate(
            ['outbox_id' => $message->id, 'customer_id' => $customer->id],
            ['event' => $message->type, 'status' => 'pending'],
        );

        if ($delivery->wasRecentlyCreated) {
            DeliverWebhook::dispatch($delivery->id);
        }
    }
}
