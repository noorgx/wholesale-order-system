<?php

declare(strict_types=1);

namespace App\Application\Ordering;

use App\Domain\Ordering\OrderStatus;
use App\Models\Order;
use Throwable;

/** Orders still waiting for credit approval after the hold window are cancelled and their stock freed. */
final class ExpireHeldOrders
{
    public function __construct(private readonly TransitionOrder $transitions) {}

    public function handle(int $holdHours): int
    {
        $count = 0;
        Order::query()
            ->where('status', OrderStatus::PendingApproval->value)
            ->where('placed_at', '<', now()->subHours($holdHours))
            ->orderBy('id')
            ->each(function (Order $order) use (&$count, $holdHours) {
                try {
                    $this->transitions->cancel($order, null, "Not approved within {$holdHours} h");
                    $count++;
                } catch (ConcurrentUpdate) {
                    // Someone approved or cancelled it meanwhile: leave it.
                } catch (Throwable $e) {
                    report($e);
                }
            });

        return $count;
    }
}
