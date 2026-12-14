<?php

arch('domain code has no framework or database dependency')
    ->expect('App\Domain')
    ->not->toUse(['Illuminate', 'App\Models', 'App\Http', 'App\Application', 'Filament'])
    ->toUseStrictTypes();

arch('application layer does not depend on HTTP or the admin UI')
    ->expect('App\Application')
    ->not->toUse(['App\Http', 'Filament', 'Inertia']);

arch('no debug calls')
    ->expect(['dd', 'dump', 'ray', 'var_dump'])
    ->not->toBeUsed();
