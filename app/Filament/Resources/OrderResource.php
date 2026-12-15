<?php

namespace App\Filament\Resources;

use App\Application\Ordering\ConcurrentUpdate;
use App\Application\Ordering\TransitionOrder;
use App\Domain\Ordering\IllegalTransition;
use App\Domain\Ordering\OrderStatus;
use App\Filament\Resources\OrderResource\Pages;
use App\Models\Order;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\RepeatableEntry\TableColumn;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-shopping-cart';

    protected static string|UnitEnum|null $navigationGroup = 'Sales';

    protected static ?int $navigationSort = -1;

    /** Relations the order page shows; loaded once, never lazily. */
    public const VIEW_RELATIONS = ['customer', 'lines', 'history.user', 'invoice'];

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->can('orders.view-all');
    }

    public static function getNavigationBadge(): ?string
    {
        $n = Order::query()->where('status', OrderStatus::PendingApproval->value)->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function statusColor(OrderStatus $s): string
    {
        return match ($s) {
            OrderStatus::PendingApproval => 'warning',
            OrderStatus::Confirmed => 'info',
            OrderStatus::Picking => 'primary',
            OrderStatus::Shipped, OrderStatus::Completed => 'success',
            OrderStatus::Cancelled => 'gray',
        };
    }

    public static function table(Table $table): Table
    {
        $currency = (string) config('wholesale.currency');

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('customer'))
            ->columns([
                TextColumn::make('id')->label('Order')->formatStateUsing(fn (Order $r) => $r->number)->sortable()->fontFamily('mono')
                    ->searchable(query: fn (Builder $query, string $search) => $query->where('id', (int) ltrim(str_ireplace('SO-', '', $search), '0'))),
                TextColumn::make('customer.name')->searchable()->limit(30),
                TextColumn::make('status')->badge()->formatStateUsing(fn (OrderStatus $state) => $state->label())->color(fn (OrderStatus $state) => self::statusColor($state)),
                TextColumn::make('po_number')->label('PO')->toggleable(),
                TextColumn::make('total_cents')->label('Total')->money($currency, divideBy: 100)->sortable(),
                TextColumn::make('placed_at')->dateTime('d M Y H:i')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(collect(OrderStatus::cases())->mapWithKeys(fn ($s) => [$s->value => $s->label()])->all()),
                SelectFilter::make('customer')->relationship('customer', 'name')->searchable(),
            ])
            ->recordActions([ViewAction::make()])
            ->defaultSort('id', 'desc');
    }

    public static function infolist(Schema $schema): Schema
    {
        $currency = (string) config('wholesale.currency');

        return $schema->components([
            Section::make()->columns(4)->schema([
                TextEntry::make('number')->label('Order'),
                TextEntry::make('status')->badge()->formatStateUsing(fn (OrderStatus $state) => $state->label())->color(fn (OrderStatus $state) => self::statusColor($state)),
                TextEntry::make('customer.name'),
                TextEntry::make('po_number')->label('PO')->placeholder('none'),
                TextEntry::make('subtotal_cents')->label('Net')->money($currency, divideBy: 100),
                TextEntry::make('discount_cents')->label('Discount')->money($currency, divideBy: 100),
                TextEntry::make('tax_cents')->label('Tax')->money($currency, divideBy: 100),
                TextEntry::make('total_cents')->label('Total')->money($currency, divideBy: 100)->weight('bold'),
                TextEntry::make('invoice.number')->label('Invoice')->placeholder('not yet'),
                TextEntry::make('placed_at')->dateTime('d M Y H:i'),
                TextEntry::make('shipped_at')->dateTime('d M Y H:i')->placeholder('not yet'),
                TextEntry::make('notes')->placeholder('none'),
            ]),
            Section::make('Lines')->schema([
                RepeatableEntry::make('lines')->hiddenLabel()->table([
                    TableColumn::make('SKU'),
                    TableColumn::make('Item'),
                    TableColumn::make('Qty'),
                    TableColumn::make('Unit'),
                    TableColumn::make('Rule'),
                    TableColumn::make('Net'),
                ])->schema([
                    TextEntry::make('sku')->label('SKU'),
                    TextEntry::make('name'),
                    TextEntry::make('qty'),
                    TextEntry::make('unit_cents')->label('Unit price')->money($currency, divideBy: 100),
                    TextEntry::make('price_rule')->label('Price rule')->badge()->color('gray'),
                    TextEntry::make('net_cents')->label('Net')->money($currency, divideBy: 100),
                ]),
            ]),
            Section::make('History')->schema([
                RepeatableEntry::make('history')->hiddenLabel()->table([
                    TableColumn::make('When'),
                    TableColumn::make('Status'),
                    TableColumn::make('By'),
                    TableColumn::make('Reason'),
                ])->schema([
                    TextEntry::make('created_at')->dateTime('d M H:i'),
                    TextEntry::make('to_status'),
                    TextEntry::make('user.name')->placeholder('system'),
                    TextEntry::make('reason')->placeholder(''),
                ]),
            ]),
        ]);
    }

    /**
     * Header actions for the order page. Each one checks role, status and version.
     *
     * @return list<Action>
     */
    public static function transitionActions(): array
    {
        $run = function (Order $record, callable $fn, string $done) {
            try {
                $fn(app(TransitionOrder::class), $record);
                Notification::make()->title($done)->success()->send();
                // refresh() reloads top-level relations only; the page also shows history.user.
                $record->refresh()->load(self::VIEW_RELATIONS);
            } catch (ConcurrentUpdate|IllegalTransition $e) {
                Notification::make()->title($e->getMessage())->danger()->send();
            }
        };

        return [
            Action::make('approve')->color('success')->icon('heroicon-o-check')->requiresConfirmation()
                ->visible(fn (Order $record) => $record->status === OrderStatus::PendingApproval && auth()->user()?->can('approve', $record))
                ->action(fn (Order $record) => $run($record, fn ($t, $o) => $t->approve($o, auth()->user()?->id, $o->version), 'Approved')),
            Action::make('pick')->label('Start picking')->icon('heroicon-o-clipboard-document-list')
                ->visible(fn (Order $record) => $record->status === OrderStatus::Confirmed && auth()->user()?->can('pick', $record))
                ->action(fn (Order $record) => $run($record, fn ($t, $o) => $t->startPicking($o, auth()->user()?->id, $o->version), 'Picking started')),
            Action::make('ship')->color('success')->icon('heroicon-o-truck')->requiresConfirmation()
                ->modalDescription('Deducts stock and issues the invoice.')
                ->visible(fn (Order $record) => $record->status === OrderStatus::Picking && auth()->user()?->can('ship', $record))
                ->action(fn (Order $record) => $run($record, fn ($t, $o) => $t->ship($o, auth()->user()?->id, $o->version), 'Shipped, invoice issued')),
            Action::make('cancel')->color('danger')->icon('heroicon-o-x-mark')
                ->schema([TextInput::make('reason')->required()->maxLength(255)])
                ->visible(fn (Order $record) => $record->status->holdsStock() && auth()->user()?->can('cancel', $record))
                ->action(fn (Order $record, array $data) => $run($record, fn ($t, $o) => $t->cancel($o, auth()->user()?->id, $data['reason'], $o->version), 'Cancelled, stock released')),
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOrders::route('/'),
            'view' => Pages\ViewOrder::route('/{record}'),
        ];
    }
}
