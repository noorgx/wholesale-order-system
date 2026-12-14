<?php

declare(strict_types=1);

namespace App\Domain\Shared;

use InvalidArgumentException;

/**
 * Integer minor units (cents). One currency per install, set in config.
 */
final readonly class Money
{
    public function __construct(public int $cents) {}

    public static function zero(): self
    {
        return new self(0);
    }

    public function plus(self $other): self
    {
        return new self($this->cents + $other->cents);
    }

    public function minus(self $other): self
    {
        return new self($this->cents - $other->cents);
    }

    public function times(int $qty): self
    {
        return new self($this->cents * $qty);
    }

    /** Basis points (1 bps = 0.01%), rounded half up. */
    public function percentBps(int $bps): self
    {
        if ($bps < 0) {
            throw new InvalidArgumentException('Basis points must be >= 0');
        }

        return new self(intdiv($this->cents * $bps + 5000, 10000));
    }

    public function greaterThan(self $other): bool
    {
        return $this->cents > $other->cents;
    }
}
