<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Cache;

/**
 * Shared across workers through the cache (Redis). Opens after N straight
 * failures, stays open for the cool-off, then lets traffic try again.
 */
final class CircuitBreaker
{
    public function __construct(private readonly string $name, private readonly int $threshold = 5, private readonly int $coolOffSeconds = 60) {}

    public function isOpen(): bool
    {
        return Cache::has($this->key('open'));
    }

    public function retryAfter(): int
    {
        $until = (int) Cache::get($this->key('open'), 0);

        return max(1, $until - now()->getTimestamp());
    }

    public function failure(): void
    {
        Cache::add($this->key('fails'), 0, 600);
        $fails = (int) Cache::increment($this->key('fails'));
        if ($fails >= $this->threshold) {
            Cache::put($this->key('open'), now()->getTimestamp() + $this->coolOffSeconds, $this->coolOffSeconds);
            Cache::forget($this->key('fails'));
        }
    }

    public function success(): void
    {
        Cache::forget($this->key('fails'));
    }

    private function key(string $part): string
    {
        return "breaker:{$this->name}:{$part}";
    }
}
