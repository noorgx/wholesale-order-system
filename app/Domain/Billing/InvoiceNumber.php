<?php

declare(strict_types=1);

namespace App\Domain\Billing;

final class InvoiceNumber
{
    public static function format(int $year, int $sequence): string
    {
        return sprintf('INV-%d-%06d', $year, $sequence);
    }

    public static function dueDate(\DateTimeImmutable $issued, int $termsDays): \DateTimeImmutable
    {
        return $issued->modify("+{$termsDays} days");
    }
}
