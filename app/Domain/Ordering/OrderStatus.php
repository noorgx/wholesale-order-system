<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

enum OrderStatus: string
{
    case PendingApproval = 'pending_approval';
    case Confirmed = 'confirmed';
    case Picking = 'picking';
    case Shipped = 'shipped';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    /** @return list<self> */
    public function next(): array
    {
        return match ($this) {
            self::PendingApproval => [self::Confirmed, self::Cancelled],
            self::Confirmed => [self::Picking, self::Cancelled],
            self::Picking => [self::Shipped, self::Cancelled],
            self::Shipped => [self::Completed],
            self::Completed, self::Cancelled => [],
        };
    }

    public function canMoveTo(self $to): bool
    {
        return in_array($to, $this->next(), true);
    }

    /** Stock is held (reserved) in these states and released on cancel. */
    public function holdsStock(): bool
    {
        return in_array($this, [self::PendingApproval, self::Confirmed, self::Picking], true);
    }

    public function isFinal(): bool
    {
        return $this->next() === [];
    }

    public function label(): string
    {
        return ucfirst(str_replace('_', ' ', $this->value));
    }
}
