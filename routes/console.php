<?php

use App\Application\Ordering\ExpireHeldOrders;
use App\Jobs\RelayOutboxMessage;
use App\Models\OutboxMessage;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('outbox:relay {--older-than=10 : seconds} {--limit=500}', function () {
    // Safety net for messages whose after-commit dispatch was lost (Redis down, worker crash).
    $ids = OutboxMessage::query()
        ->whereNull('dispatched_at')
        ->where('created_at', '<', now()->subSeconds((int) $this->option('older-than')))
        ->orderBy('created_at')
        ->limit((int) $this->option('limit'))
        ->pluck('id');
    $ids->each(fn (string $id) => RelayOutboxMessage::dispatch($id));
    $this->info("Re-dispatched {$ids->count()} outbox messages");
})->purpose('Dispatch outbox messages that were not relayed');

Artisan::command('outbox:prune {--days=14}', function () {
    $n = OutboxMessage::query()->whereNotNull('dispatched_at')->where('dispatched_at', '<', now()->subDays((int) $this->option('days')))->delete();
    $this->info("Pruned {$n} outbox messages");
})->purpose('Delete relayed outbox messages older than N days');

Artisan::command('orders:expire-held', function (ExpireHeldOrders $expire) {
    $n = $expire->handle((int) config('wholesale.hold_hours'));
    $this->info("Cancelled {$n} held orders");
})->purpose('Cancel orders not approved within the hold window and free their stock');

Artisan::command('idempotency:prune', function () {
    $done = DB::table('idempotency_keys')->where('created_at', '<', now()->subDay())->delete();
    $stuck = DB::table('idempotency_keys')->whereNull('status')->where('created_at', '<', now()->subMinutes(5))->delete();
    $this->info("Pruned {$done} expired and {$stuck} abandoned idempotency keys");
})->purpose('Delete idempotency keys older than 24 h and abandoned in-flight keys');

Schedule::command('outbox:relay')->everyTenSeconds()->withoutOverlapping()->onOneServer();
Schedule::command('orders:expire-held')->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command('idempotency:prune')->hourly()->onOneServer();
Schedule::command('outbox:prune')->daily()->onOneServer();
Schedule::command('horizon:snapshot')->everyFiveMinutes();
Schedule::command('queue:prune-failed --hours=720')->daily();

Artisan::command('demo:tokens {--count=20}', function () {
    // Load test helper: one API token per demo buyer, printed one per line. Never run in production.
    abort_if(app()->isProduction(), 1, 'Not in production');
    User::query()->whereNotNull('customer_id')->orderBy('id')->limit((int) $this->option('count'))->get()
        ->each(fn ($u) => $this->line($u->createToken('loadtest', ['catalog:read', 'orders:read', 'orders:write'])->plainTextToken));
})->purpose('Print API tokens for demo buyers (load testing)');
