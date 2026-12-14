<?php

namespace App\Filament\Resources;

use App\Filament\Resources\WebhookDeliveryResource\Pages;
use App\Jobs\DeliverWebhook;
use App\Models\WebhookDelivery;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class WebhookDeliveryResource extends Resource
{
    protected static ?string $model = WebhookDelivery::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-arrow-path-rounded-square';

    protected static string|UnitEnum|null $navigationGroup = 'System';

    protected static ?string $navigationLabel = 'Webhook deliveries';

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->hasRole('admin');
    }

    public static function getNavigationBadge(): ?string
    {
        $n = WebhookDelivery::query()->where('status', 'dead')->count();

        return $n > 0 ? (string) $n : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('customer'))
            ->columns([
                TextColumn::make('event')->badge()->color('gray'),
                TextColumn::make('customer.name')->limit(30),
                TextColumn::make('status')->badge()->color(fn (string $state) => ['delivered' => 'success', 'dead' => 'danger', 'failed' => 'warning'][$state] ?? 'gray'),
                TextColumn::make('attempts'),
                TextColumn::make('last_http_status')->label('HTTP'),
                TextColumn::make('last_error')->limit(40)->toggleable(),
                TextColumn::make('updated_at')->since()->sortable(),
            ])
            ->filters([SelectFilter::make('status')->options(['pending' => 'Pending', 'failed' => 'Failed', 'dead' => 'Dead', 'delivered' => 'Delivered'])])
            ->recordActions([
                Action::make('replay')->icon('heroicon-o-arrow-path')->requiresConfirmation()
                    ->visible(fn (WebhookDelivery $record) => $record->status === 'dead')
                    ->action(function (WebhookDelivery $record) {
                        $record->update(['status' => 'pending', 'attempts' => 0, 'last_error' => null]);
                        DeliverWebhook::dispatch($record->id);
                        Notification::make()->title('Queued again')->success()->send();
                    }),
            ])
            ->defaultSort('id', 'desc');
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListWebhookDeliveries::route('/')];
    }
}
