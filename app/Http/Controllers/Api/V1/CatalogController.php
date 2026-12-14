<?php

namespace App\Http\Controllers\Api\V1;

use App\Application\Catalog\CatalogService;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\CatalogItemResource;
use App\Models\PriceTier;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CatalogController extends Controller
{
    public function __construct(private readonly CatalogService $catalog) {}

    /**
     * List products with your prices.
     *
     * Prices are for the caller's price tier at quantity 1; `volume_breaks` lists cheaper unit prices for larger quantities.
     * Cursor paginated.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:64'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $page = $this->catalog->search($this->tier($request), $request->string('q')->value() ?: null, $request->string('category')->value() ?: null, $request->integer('per_page', 24));

        return CatalogItemResource::collection($page);
    }

    /** Get one product by SKU. */
    public function show(Request $request, string $sku): CatalogItemResource
    {
        $item = $this->catalog->find($this->tier($request), $sku);
        abort_if($item === null, 404, 'Unknown SKU');

        return new CatalogItemResource($item);
    }

    private function tier(Request $request): PriceTier
    {
        $customer = $request->user()?->customer;

        return $customer !== null ? $customer->priceTier : PriceTier::query()->orderBy('discount_bps')->firstOrFail();
    }
}
