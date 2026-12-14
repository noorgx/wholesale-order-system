<?php

namespace App\Filament\Resources;

use App\Application\Inventory\StockService;
use App\Filament\Resources\StockLevelResource\Pages;
use App\Models\StockLevel;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use InvalidArgumentException;
use UnitEnum;

class StockLevelResource extends Resource
{
    protected static ?string $model = StockLevel::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-archive-box';

    protected static string|UnitEnum|null $navigationGroup = 'Warehouse';

    protected static ?string $navigationLabel = 'Stock';

    protected static ?string $modelLabel = 'stock level';

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->can('stock.manage');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['product', 'warehouse']))
            ->columns([
                TextColumn::make('product.sku')->label('SKU')->searchable()->fontFamily('mono'),
                TextColumn::make('product.name')->label('Product')->searchable()->limit(36),
                TextColumn::make('warehouse.code')->label('Warehouse')->badge(),
                TextColumn::make('on_hand')->numeric()->sortable(),
                TextColumn::make('reserved')->numeric()->sortable(),
                TextColumn::make('available')->numeric()
                    ->state(fn (StockLevel $r) => $r->available)
                    ->color(fn (StockLevel $r) => $r->available <= $r->reorder_point ? 'danger' : null),
                TextColumn::make('reorder_point')->numeric()->toggleable(),
            ])
            ->filters([
                SelectFilter::make('warehouse')->relationship('warehouse', 'code'),
                Filter::make('low')->label('At or below reorder point')
                    ->query(fn (Builder $query) => $query->whereRaw('on_hand - reserved <= reorder_point')),
            ])
            ->recordActions([
                Action::make('receive')->icon('heroicon-o-arrow-down-tray')
                    ->schema([TextInput::make('qty')->numeric()->required()->minValue(1), TextInput::make('note')->maxLength(255)])
                    ->action(function (StockLevel $record, array $data) {
                        app(StockService::class)->receive($record->id, (int) $data['qty'], auth()->user()?->id, $data['note'] ?? 'Goods receipt');
                        Notification::make()->title('Stock received')->success()->send();
                    }),
                Action::make('adjust')->icon('heroicon-o-adjustments-horizontal')->color('gray')
                    ->schema([TextInput::make('delta')->label('Change (+/-)')->numeric()->required(), TextInput::make('note')->required()->maxLength(255)])
                    ->action(function (StockLevel $record, array $data) {
                        try {
                            app(StockService::class)->adjust($record->id, (int) $data['delta'], auth()->user()?->id, $data['note']);
                            Notification::make()->title('Stock adjusted')->success()->send();
                        } catch (InvalidArgumentException $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
            ])
            ->defaultSort('id');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListStockLevels::route('/')];
    }
}
