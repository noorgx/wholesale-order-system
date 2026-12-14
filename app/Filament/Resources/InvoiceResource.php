<?php

namespace App\Filament\Resources;

use App\Application\Ordering\ConcurrentUpdate;
use App\Application\Ordering\TransitionOrder;
use App\Filament\Resources\InvoiceResource\Pages;
use App\Jobs\GenerateInvoicePdf;
use App\Models\Invoice;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;
use UnitEnum;

class InvoiceResource extends Resource
{
    protected static ?string $model = Invoice::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-document-text';

    protected static string|UnitEnum|null $navigationGroup = 'Accounts';

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->can('invoices.view');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('customer'))
            ->columns([
                TextColumn::make('number')->searchable()->sortable()->fontFamily('mono'),
                TextColumn::make('customer.name')->searchable()->limit(30),
                TextColumn::make('status')->badge()
                    ->state(fn (Invoice $r) => $r->isOverdue() ? 'overdue' : $r->status)
                    ->color(fn (string $state) => ['paid' => 'success', 'overdue' => 'danger', 'void' => 'gray'][$state] ?? 'warning'),
                TextColumn::make('total_cents')->label('Total')->money(config('wholesale.currency'), divideBy: 100)->sortable(),
                TextColumn::make('issued_on')->date('d M Y')->sortable(),
                TextColumn::make('due_on')->date('d M Y')->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')->options(['issued' => 'Issued', 'paid' => 'Paid', 'void' => 'Void']),
                Filter::make('overdue')->query(fn (Builder $query) => $query->where('status', 'issued')->where('due_on', '<', now()->toDateString())),
            ])
            ->recordActions([
                Action::make('pdf')->label('PDF')->icon('heroicon-o-arrow-down-tray')->color('gray')
                    ->action(function (Invoice $record) {
                        if ($record->pdf_path === null) {
                            GenerateInvoicePdf::dispatch($record->id);
                            Notification::make()->title('PDF is being generated, try again in a few seconds')->info()->send();

                            return null;
                        }

                        return Storage::disk('invoices')->download($record->pdf_path, $record->number.'.pdf');
                    }),
                Action::make('markPaid')->label('Mark paid')->icon('heroicon-o-banknotes')->color('success')->requiresConfirmation()
                    ->visible(fn (Invoice $record) => $record->status === Invoice::ISSUED && auth()->user()?->can('markPaid', $record))
                    ->action(function (Invoice $record) {
                        try {
                            app(TransitionOrder::class)->markPaid($record->load('order'), auth()->user()?->id);
                            Notification::make()->title('Paid, order completed')->success()->send();
                        } catch (ConcurrentUpdate $e) {
                            Notification::make()->title($e->getMessage())->danger()->send();
                        }
                    }),
            ])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListInvoices::route('/')];
    }
}
