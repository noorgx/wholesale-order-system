<?php

declare(strict_types=1);

namespace App\Application\Ordering;

use RuntimeException;

final class ConcurrentUpdate extends RuntimeException
{
    public function __construct(string $what)
    {
        parent::__construct("{$what} was changed by someone else. Reload and try again.");
    }
}
