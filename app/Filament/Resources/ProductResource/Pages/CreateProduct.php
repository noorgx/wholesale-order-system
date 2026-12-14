<?php

namespace App\Filament\Resources\ProductResource\Pages;

use App\Filament\Resources\ProductResource;
use App\Models\StockLevel;
use App\Models\Warehouse;
use Filament\Resources\Pages\CreateRecord;

class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;

    /** A new product gets an empty stock row in every warehouse. */
    protected function afterCreate(): void
    {
        foreach (Warehouse::query()->pluck('id') as $warehouseId) {
            StockLevel::firstOrCreate(['product_id' => $this->record->getKey(), 'warehouse_id' => $warehouseId]);
        }
    }
}
