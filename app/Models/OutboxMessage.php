<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $type
 * @property string $aggregate_type
 * @property int $aggregate_id
 * @property array<string, mixed> $payload
 * @property Carbon $created_at
 * @property Carbon|null $dispatched_at
 */
#[Fillable(['type', 'aggregate_type', 'aggregate_id', 'payload', 'dispatched_at'])]
class OutboxMessage extends Model
{
    use HasUlids;

    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return ['payload' => 'array', 'dispatched_at' => 'datetime'];
    }
}
