<?php

declare(strict_types=1);

namespace App\Application\Ordering;

use DomainException;

final class UnknownProducts extends DomainException
{
    /** @param list<string> $skus */
    public function __construct(public readonly array $skus)
    {
        parent::__construct('Unknown or inactive SKUs: '.implode(', ', $skus));
    }
}
