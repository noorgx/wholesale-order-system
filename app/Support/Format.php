<?php

declare(strict_types=1);

namespace App\Support;

final class Format
{
    public static function money(int $cents, ?string $currency = null): string
    {
        $currency ??= (string) config('wholesale.currency');

        return number_format($cents / 100, 2, '.', ',').' '.$currency;
    }

    public static function bps(int $bps): string
    {
        return rtrim(rtrim(number_format($bps / 100, 2), '0'), '.').'%';
    }
}
