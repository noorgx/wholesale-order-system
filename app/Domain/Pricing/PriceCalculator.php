<?php

declare(strict_types=1);

namespace App\Domain\Pricing;

use App\Domain\Shared\Money;
use InvalidArgumentException;

/**
 * Unit price for a customer: the lowest of the tier discount on the list price
 * and the best volume break the quantity reaches. Tax is per line, half up.
 */
final class PriceCalculator
{
    /**
     * @param  list<VolumeBreak>  $breaks  breaks for this product and the customer's tier
     */
    public function price(Money $listUnit, int $qty, int $tierDiscountBps, array $breaks, int $taxRateBps): LinePrice
    {
        if ($qty < 1) {
            throw new InvalidArgumentException('Quantity must be at least 1');
        }
        if ($tierDiscountBps > 10000) {
            throw new InvalidArgumentException('Discount cannot exceed 100%');
        }

        $unit = $listUnit->minus($listUnit->percentBps($tierDiscountBps));
        $rule = $tierDiscountBps > 0 ? 'tier' : 'list';

        foreach ($breaks as $break) {
            if ($qty >= $break->minQty && $unit->greaterThan($break->unitPrice)) {
                $unit = $break->unitPrice;
                $rule = 'volume:'.$break->minQty;
            }
        }

        $net = $unit->times($qty);
        $tax = $net->percentBps($taxRateBps);

        return new LinePrice($qty, $listUnit, $unit, $net, $taxRateBps, $tax, $net->plus($tax), $rule);
    }
}
