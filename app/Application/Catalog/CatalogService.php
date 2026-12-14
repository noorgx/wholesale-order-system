<?php

declare(strict_types=1);

namespace App\Application\Catalog;

use App\Domain\Pricing\PriceCalculator;
use App\Domain\Pricing\VolumeBreak;
use App\Domain\Shared\Money;
use App\Models\PriceTier;
use App\Models\Product;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Support\Facades\DB;

final class CatalogService
{
    public function __construct(private readonly PriceCalculator $prices) {}

    /**
     * @return CursorPaginator<int, CatalogItem>
     */
    public function search(PriceTier $tier, ?string $q, ?string $category, int $perPage = 24): CursorPaginator
    {
        $page = Product::query()
            ->where('active', true)
            ->when($category, fn ($query) => $query->where('category', $category))
            ->when($q, fn ($query) => $query->where(fn ($w) => $w->where('sku', 'like', $q.'%')->orWhere('name', 'like', '%'.$q.'%')))
            ->with(['volumeBreaks' => fn ($b) => $b->where('price_tier_id', $tier->id)->orderBy('min_qty')])
            ->orderBy('name')->orderBy('id')
            ->cursorPaginate(min(100, max(1, $perPage)));

        $available = $this->available(array_values(array_map('intval', $page->getCollection()->pluck('id')->all())));

        $page->setCollection($page->getCollection()->map(fn (Product $p) => $this->item($p, $tier, $available[$p->id] ?? 0)));

        return $page;
    }

    public function find(PriceTier $tier, string $sku): ?CatalogItem
    {
        $product = Product::query()->where('active', true)->where('sku', $sku)
            ->with(['volumeBreaks' => fn ($b) => $b->where('price_tier_id', $tier->id)->orderBy('min_qty')])
            ->first();

        return $product === null ? null : $this->item($product, $tier, $this->available([$product->id])[$product->id] ?? 0);
    }

    /** @return list<string> */
    public function categories(): array
    {
        return array_values(array_map('strval', Product::query()->where('active', true)->distinct()->orderBy('category')->pluck('category')->all()));
    }

    /**
     * @param  list<int>  $productIds
     * @return array<int, int>
     */
    private function available(array $productIds): array
    {
        if ($productIds === []) {
            return [];
        }

        return DB::table('stock_levels')
            ->whereIn('product_id', $productIds)
            ->groupBy('product_id')
            ->selectRaw('product_id, SUM(GREATEST(on_hand - reserved, 0)) AS available')
            ->pluck('available', 'product_id')
            ->map(fn ($v) => (int) $v)
            ->all();
    }

    private function item(Product $p, PriceTier $tier, int $available): CatalogItem
    {
        $breaks = array_values($p->volumeBreaks->map(fn ($b) => new VolumeBreak($b->min_qty, new Money($b->unit_price_cents)))->all());
        $unit = $this->prices->price(new Money($p->list_price_cents), 1, $tier->discount_bps, $breaks, $p->tax_rate_bps)->unit;

        return new CatalogItem(
            $p->id, $p->sku, $p->name, $p->description, $p->category, $p->unit,
            $p->list_price_cents, $unit->cents, $p->tax_rate_bps, $available,
            array_values($p->volumeBreaks->map(fn ($b) => ['min_qty' => $b->min_qty, 'unit_cents' => min($b->unit_price_cents, $unit->cents)])->all()),
        );
    }
}
