<?php

namespace App\Observers;

use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\Product;
use Illuminate\Database\Eloquent\Model;

/**
 * Who changed money-relevant settings, and from what to what: customer credit,
 * terms and tier; product prices and tax. Order and stock history have their own tables.
 */
class AuditObserver
{
    /** @var array<class-string, list<string>> */
    public const TRACKED = [
        Customer::class => ['credit_limit_cents', 'payment_terms_days', 'price_tier_id', 'webhook_url'],
        Product::class => ['list_price_cents', 'tax_rate_bps', 'active'],
    ];

    public function created(Model $model): void
    {
        $this->write($model, 'created', array_intersect_key($model->getAttributes(), array_flip(self::TRACKED[$model::class] ?? [])));
    }

    public function updated(Model $model): void
    {
        $changes = [];
        foreach (self::TRACKED[$model::class] ?? [] as $field) {
            if ($model->wasChanged($field)) {
                $changes[$field] = ['from' => $model->getOriginal($field), 'to' => $model->getAttribute($field)];
            }
        }
        if ($changes !== []) {
            $this->write($model, 'updated', $changes);
        }
    }

    public function deleted(Model $model): void
    {
        $this->write($model, 'deleted', null);
    }

    /** @param array<string, mixed>|null $changes */
    private function write(Model $model, string $action, ?array $changes): void
    {
        AuditLog::create([
            'user_id' => auth()->user()?->getAuthIdentifier(),
            'action' => $action,
            'subject_type' => class_basename($model),
            'subject_id' => (int) $model->getKey(),
            'changes' => $changes,
        ]);
    }
}
