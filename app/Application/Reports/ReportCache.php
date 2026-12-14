<?php

declare(strict_types=1);

namespace App\Application\Reports;

use Illuminate\Support\Facades\Cache;

/**
 * Invalidation by version: any order or invoice change bumps the version,
 * which changes every report cache key. Old keys age out by TTL.
 */
final class ReportCache
{
    private const KEY = 'reports:version';

    public static function version(): int
    {
        return (int) Cache::get(self::KEY, 1);
    }

    public static function bump(): void
    {
        if (! Cache::has(self::KEY)) {
            Cache::forever(self::KEY, 1);
        }
        Cache::increment(self::KEY);
    }
}
