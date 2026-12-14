<?php

declare(strict_types=1);

namespace App\Domain\Shared;

/**
 * Exponential backoff with equal jitter: half the window fixed, half random.
 */
final class Backoff
{
    /**
     * @param  callable(int, int): int  $random  inclusive range, injectable for tests
     */
    public static function seconds(int $attempt, int $base = 5, int $cap = 3600, ?callable $random = null): int
    {
        $random ??= random_int(...);
        $window = min($cap, $base * (2 ** max(0, $attempt - 1)));
        $half = intdiv($window, 2);

        return $half + $random(0, $window - $half);
    }
}
