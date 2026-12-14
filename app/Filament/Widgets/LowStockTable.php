<?php

namespace App\Filament\Widgets;

use App\Models\StockLevel;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

class LowStockTable extends TableWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    protected static ?string $heading = 'At or below reorder point';

    public static function canView(): bool
    {
        return (bool) auth()->user()?->can('stock.manage') || (bool) auth()->user()?->can('reports.view');
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(StockLevel::query()->with(['product', 'warehouse'])->whereRaw('on_hand - reserved <= reorder_point')->orderByRaw('on_hand - reserved - reorder_point'))
            ->columns([
                TextColumn::make('product.sku')->label('SKU')->fontFamily('mono'),
                TextColumn::make('product.name')->label('Product')->limit(40),
                TextColumn::make('warehouse.code')->label('WH')->badge(),
                TextColumn::make('available')->state(fn (StockLevel $r) => $r->available)->color('danger'),
                TextColumn::make('reorder_point'),
            ])
            ->paginated([5, 10]);
    }
}
