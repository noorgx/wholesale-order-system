<?php

namespace App\Filament\Support;

use Filament\Forms\Components\TextInput;

/** Shows euros, stores integer cents. */
final class MoneyInput
{
    public static function make(string $name, string $label): TextInput
    {
        return TextInput::make($name)
            ->label($label)
            ->numeric()
            ->minValue(0)
            ->step('0.01')
            ->suffix((string) config('wholesale.currency'))
            ->formatStateUsing(fn ($state) => $state === null ? null : number_format(((int) $state) / 100, 2, '.', ''))
            ->dehydrateStateUsing(fn ($state) => $state === null || $state === '' ? null : (int) round(((float) $state) * 100));
    }
}
