<?php

namespace App\Policies;

use App\Domain\Ordering\OrderStatus;
use App\Models\Order;
use App\Models\User;

class OrderPolicy
{
    public function view(User $user, Order $order): bool
    {
        return $user->customer_id !== null
            ? $user->customer_id === $order->customer_id
            : $user->can('orders.view-all');
    }

    /** Customers may cancel their own order until picking starts; sales until it ships. */
    public function cancel(User $user, Order $order): bool
    {
        if ($user->customer_id !== null) {
            return $user->customer_id === $order->customer_id
                && in_array($order->status, [OrderStatus::PendingApproval, OrderStatus::Confirmed], true);
        }

        return $user->can('orders.cancel-any');
    }

    public function approve(User $user, Order $order): bool
    {
        return $user->customer_id === null && $user->can('orders.approve');
    }

    public function pick(User $user, Order $order): bool
    {
        return $user->customer_id === null && $user->can('orders.fulfil');
    }

    public function ship(User $user, Order $order): bool
    {
        return $this->pick($user, $order);
    }
}
