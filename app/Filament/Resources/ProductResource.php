<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ProductResource\Pages;
use App\Filament\Support\MoneyInput;
use App\Models\Product;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use UnitEnum;

class ProductResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-cube';

    protected static string|UnitEnum|null $navigationGroup = 'Catalog';

    protected static ?string $recordTitleAttribute = 'name';

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->can('catalog.manage');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Product')->columns(2)->schema([
                TextInput::make('sku')->label('SKU')->required()->maxLength(64)->unique(ignoreRecord: true),
                TextInput::make('name')->required()->maxLength(255),
                Select::make('category')->required()->searchable()
                    ->options(fn () => Product::query()->distinct()->orderBy('category')->pluck('category', 'category')->all())
                    ->createOptionForm([TextInput::make('category')->required()])
                    ->createOptionUsing(fn (array $data) => $data['category']),
                TextInput::make('unit')->required()->default('each')->maxLength(16),
                MoneyInput::make('list_price_cents', 'List price')->required(),
                TextInput::make('tax_rate_bps')->label('Tax rate (bps)')->helperText('1900 = 19%')->numeric()->required()->default(1900)->minValue(0)->maxValue(10000),
                Toggle::make('active')->default(true),
                Textarea::make('description')->columnSpanFull()->rows(3),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withSum('stockLevels as on_hand_total', 'on_hand')->withSum('stockLevels as reserved_total', 'reserved'))
            ->columns([
                TextColumn::make('sku')->label('SKU')->searchable()->sortable()->fontFamily('mono'),
                TextColumn::make('name')->searchable()->sortable()->limit(40),
                TextColumn::make('category')->badge()->sortable(),
                TextColumn::make('list_price_cents')->label('List price')->money(config('wholesale.currency'), divideBy: 100)->sortable(),
                TextColumn::make('available')->label('Available')->numeric()
                    ->state(fn (Product $r) => (int) $r->getAttribute('on_hand_total') - (int) $r->getAttribute('reserved_total')),
                IconColumn::make('active')->boolean(),
                TextColumn::make('updated_at')->since()->sortable()->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('category')->options(fn () => Product::query()->distinct()->orderBy('category')->pluck('category', 'category')->all()),
                TernaryFilter::make('active'),
                TrashedFilter::make(),
            ])
            ->recordActions([EditAction::make()])
            ->defaultSort('name');
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListProducts::route('/'),
            'create' => Pages\CreateProduct::route('/create'),
            'edit' => Pages\EditProduct::route('/{record}/edit'),
        ];
    }
}
