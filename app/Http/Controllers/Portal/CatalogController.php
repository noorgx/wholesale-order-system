<?php

namespace App\Http\Controllers\Portal;

use App\Application\Catalog\CatalogService;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\CatalogItemResource;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CatalogController extends Controller
{
    public function index(Request $request, CatalogService $catalog): Response
    {
        $filters = $request->validate(['q' => ['nullable', 'string', 'max:100'], 'category' => ['nullable', 'string', 'max:64'], 'cursor' => ['nullable', 'string']]);
        $tier = $request->user()->customer->priceTier;
        $page = $catalog->search($tier, $filters['q'] ?? null, $filters['category'] ?? null, 30);

        return Inertia::render('portal/Catalog', [
            'products' => CatalogItemResource::collection($page),
            'categories' => $catalog->categories(),
            'filters' => ['q' => $filters['q'] ?? '', 'category' => $filters['category'] ?? ''],
            'tier' => ['name' => $tier->name, 'discount_bps' => $tier->discount_bps],
        ]);
    }
}
