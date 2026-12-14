<?php

use App\Models\Invoice;
use App\Models\Order;
use App\Models\OutboxMessage;
use Database\Seeders\DatabaseSeeder;

it('builds demo history through the real use cases', function () {
    config(['wholesale.demo.password' => 'password', 'wholesale.demo.products' => 20, 'wholesale.demo.customers' => 3]);
    $this->seed(DatabaseSeeder::class);

    $this->artisan('demo:history', ['--orders' => 12, '--days' => 30])->assertSuccessful();

    expect(Order::query()->count())->toBeGreaterThan(0)
        ->and(Invoice::query()->count())->toBeGreaterThan(0)
        ->and(OutboxMessage::query()->whereNull('dispatched_at')->count())->toBe(0);
});
