<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

use App\Domain\Shared\Money;

/**
 * An order that takes the customer over the credit limit waits for a sales rep.
 * Exposure = unpaid invoices + open orders not yet invoiced.
 */
final class CreditPolicy
{
    public function initialStatus(Money $creditLimit, Money $exposure, Money $orderTotal): OrderStatus
    {
        return $exposure->plus($orderTotal)->greaterThan($creditLimit)
            ? OrderStatus::PendingApproval
            : OrderStatus::Confirmed;
    }
}
