<?php

declare(strict_types=1);

namespace App\Domain\Ordering;

use DomainException;

final class IllegalTransition extends DomainException
{
    public function __construct(public readonly OrderStatus $from, public readonly OrderStatus $to)
    {
        parent::__construct("Order cannot move from {$from->value} to {$to->value}");
    }
}
