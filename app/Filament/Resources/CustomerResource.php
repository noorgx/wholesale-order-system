<?php

namespace App\Filament\Resources;

use App\Filament\Resources\CustomerResource\Pages;
use App\Filament\Support\MoneyInput;
use App\Models\Customer;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use UnitEnum;

class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-building-office';

    protected static string|UnitEnum|null $navigationGroup = 'Sales';

    protected static ?string $recordTitleAttribute = 'name';

    public static function canViewAny(): bool
    {
        return (bool) auth()->user()?->can('customers.manage');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Account')->columns(2)->schema([
                TextInput::make('name')->required()->maxLength(255),
                TextInput::make('email')->label('Order email')->email()->required(),
                TextInput::make('vat_number')->label('VAT number')->maxLength(32),
                Select::make('price_tier_id')->label('Price tier')->relationship('priceTier', 'name')->required(),
                Select::make('default_warehouse_id')->label('Ships from')->relationship('defaultWarehouse', 'name'),
                Textarea::make('billing_address')->required()->rows(3),
            ]),
            Section::make('Credit')->columns(2)->schema([
                MoneyInput::make('credit_limit_cents', 'Credit limit')->required()->helperText('Orders above this wait for sales approval'),
                TextInput::make('payment_terms_days')->label('Payment terms (days)')->numeric()->required()->minValue(0)->maxValue(120)->default(30),
            ]),
            Section::make('Webhooks')->columns(2)->collapsed()->schema([
                TextInput::make('webhook_url')->url()->label('Endpoint URL')->helperText('HTTPS. Signed per Standard Webhooks.')
                    ->rule('starts_with:https://'),
                TextInput::make('webhook_secret')->label('Signing secret')->password()->revealable()
                    ->default(fn () => 'whsec_'.base64_encode(random_bytes(32)))
                    ->dehydrated(fn ($state) => filled($state)),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('priceTier')->withCount('orders'))
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('priceTier.name')->label('Tier')->badge(),
                TextColumn::make('credit_limit_cents')->label('Credit limit')->money(config('wholesale.currency'), divideBy: 100)->sortable(),
                TextColumn::make('payment_terms_days')->label('Terms')->suffix(' d'),
                TextColumn::make('orders_count')->label('Orders')->sortable(),
            ])
            ->filters([SelectFilter::make('price_tier_id')->label('Tier')->relationship('priceTier', 'name')])
            ->recordActions([
                EditAction::make(),
                Action::make('inviteBuyer')->label('Invite buyer')->icon('heroicon-o-user-plus')->color('gray')
                    ->schema([TextInput::make('name')->required(), TextInput::make('email')->email()->required()->unique('users', 'email')])
                    ->action(function (Customer $record, array $data) {
                        User::create(['name' => $data['name'], 'email' => $data['email'], 'password' => Str::password(32), 'customer_id' => $record->id]);
                        Password::sendResetLink(['email' => $data['email']]);
                        Notification::make()->title('Invitation sent to '.$data['email'])->success()->send();
                    }),
            ])
            ->defaultSort('name');
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListCustomers::route('/'),
            'create' => Pages\CreateCustomer::route('/create'),
            'edit' => Pages\EditCustomer::route('/{record}/edit'),
        ];
    }
}
