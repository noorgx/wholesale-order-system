<?php

declare(strict_types=1);

namespace App\Application\Outbox;

use App\Jobs\RelayOutboxMessage;
use App\Models\OutboxMessage;
use Illuminate\Support\Facades\DB;

/**
 * Transactional outbox: the event row commits with the business change.
 * After commit it is dispatched at once; outbox:relay sweeps anything missed.
 */
final class Outbox
{
    /** @param array<string, mixed> $payload */
    public function record(string $type, string $aggregateType, int $aggregateId, array $payload): OutboxMessage
    {
        $message = OutboxMessage::create([
            'type' => $type,
            'aggregate_type' => $aggregateType,
            'aggregate_id' => $aggregateId,
            'payload' => $payload,
        ]);

        DB::afterCommit(fn () => RelayOutboxMessage::dispatch($message->id));

        return $message;
    }
}
