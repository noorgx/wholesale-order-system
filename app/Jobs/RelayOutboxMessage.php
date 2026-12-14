<?php

namespace App\Jobs;

use App\Application\Outbox\OutboxRouter;
use App\Models\OutboxMessage;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;

/**
 * At-least-once: handlers run, then the row is marked. A crash in between
 * runs the handlers again, so every handler is idempotent.
 */
class RelayOutboxMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    public function __construct(public string $messageId)
    {
        $this->onQueue('outbox');
    }

    /** @return list<int> */
    public function backoff(): array
    {
        return [5, 30, 120, 600];
    }

    public function handle(OutboxRouter $router): void
    {
        Cache::lock("outbox:{$this->messageId}", 30)->block(5, function () use ($router) {
            $message = OutboxMessage::query()->find($this->messageId);
            if ($message === null || $message->dispatched_at !== null) {
                return;
            }
            $router->route($message);
            $message->forceFill(['dispatched_at' => now()])->save();
        });
    }
}
