<?php

use App\Models\Order;
use App\Models\OutboxMessage;
use App\Models\StockMovement;

beforeEach(function () {
    $this->w = world();
    actingWithToken($this->w->buyer);
});

it('places an order with tier and volume pricing and reserves stock', function () {
    $res = $this->withHeader('Idempotency-Key', 'k-1')
        ->postJson('/api/v1/orders', orderBody(['BOLT-1' => 10, 'TAPE-1' => 2]));

    $res->assertCreated()
        ->assertHeader('Location')
        ->assertJsonPath('data.status', 'confirmed')
        // BOLT 1000 -5% = 950 x10 = 9500; TAPE 450 - 23 (5% = 22.5, half up) = 427 x2 = 854
        ->assertJsonPath('data.subtotal_cents', 9500 + 854)
        ->assertJsonPath('data.tax_cents', 1805 + 162)
        ->assertJsonPath('data.total_cents', 10354 + 1967);

    expect(stockOf($this->w->products['BOLT-1'], $this->w->ham)->reserved)->toBe(10)
        ->and(StockMovement::query()->where('type', 'reserve')->count())->toBe(2)
        ->and(OutboxMessage::query()->where('type', 'order.placed')->count())->toBe(1);
});

it('splits a line across warehouses when the preferred one is short', function () {
    $this->withHeader('Idempotency-Key', 'k-split')->postJson('/api/v1/orders', orderBody(['BOLT-1' => 70]))->assertCreated();

    expect(stockOf($this->w->products['BOLT-1'], $this->w->ham)->reserved)->toBe(50)
        ->and(stockOf($this->w->products['BOLT-1'], $this->w->muc)->reserved)->toBe(20);
});

it('replays the first response for a repeated Idempotency-Key', function () {
    $first = $this->withHeader('Idempotency-Key', 'same')->postJson('/api/v1/orders', orderBody(['BOLT-1' => 5]));
    $second = $this->withHeader('Idempotency-Key', 'same')->postJson('/api/v1/orders', orderBody(['BOLT-1' => 5]));

    $second->assertCreated()->assertHeader('Idempotent-Replayed', 'true');
    expect($second->json('data.id'))->toBe($first->json('data.id'))
        ->and(Order::query()->count())->toBe(1)
        ->and(stockOf($this->w->products['BOLT-1'], $this->w->ham)->reserved)->toBe(5);
});

it('rejects a reused key with a different body', function () {
    $this->withHeader('Idempotency-Key', 'k')->postJson('/api/v1/orders', orderBody(['BOLT-1' => 5]))->assertCreated();
    $this->withHeader('Idempotency-Key', 'k')->postJson('/api/v1/orders', orderBody(['BOLT-1' => 6]))
        ->assertStatus(422)->assertJsonPath('type', url('/problems/idempotency-key-reused'));
});

it('requires an Idempotency-Key', function () {
    $this->postJson('/api/v1/orders', orderBody(['BOLT-1' => 1]))
        ->assertStatus(400)
        ->assertHeader('Content-Type', 'application/problem+json');
});

it('reserves nothing when one line is short, and lists every shortage', function () {
    $res = $this->withHeader('Idempotency-Key', 'short')->postJson('/api/v1/orders', orderBody(['BOLT-1' => 10, 'TAPE-1' => 6, 'GLOVE-1' => 101]));

    $res->assertStatus(409)
        ->assertJsonPath('shortages.TAPE-1', ['requested' => 6, 'available' => 5])
        ->assertJsonPath('shortages.GLOVE-1.available', 100);
    expect(Order::query()->count())->toBe(0)
        ->and(stockOf($this->w->products['BOLT-1'], $this->w->ham)->reserved)->toBe(0);
});

it('frees the key after a conflict so the buyer can retry', function () {
    $this->withHeader('Idempotency-Key', 'retry')->postJson('/api/v1/orders', orderBody(['TAPE-1' => 6]))->assertStatus(409);
    $this->withHeader('Idempotency-Key', 'retry')->postJson('/api/v1/orders', orderBody(['TAPE-1' => 6]))->assertStatus(409);
    $this->withHeader('Idempotency-Key', 'retry2')->postJson('/api/v1/orders', orderBody(['TAPE-1' => 5]))->assertCreated();
});

it('rejects unknown and inactive SKUs', function () {
    $this->w->products['GLOVE-1']->update(['active' => false]);

    $this->withHeader('Idempotency-Key', 'u')->postJson('/api/v1/orders', orderBody(['NOPE' => 1, 'GLOVE-1' => 1]))
        ->assertStatus(422)->assertJsonPath('skus', ['GLOVE-1', 'NOPE']);
});

it('validates the body as problem details', function () {
    $this->withHeader('Idempotency-Key', 'v')->postJson('/api/v1/orders', ['lines' => [['sku' => 'BOLT-1', 'qty' => 0]]])
        ->assertStatus(422)
        ->assertJsonPath('type', url('/problems/validation'))
        ->assertJsonStructure(['errors' => ['lines.0.qty']]);
});

it('puts an order over the credit limit on hold', function () {
    $this->w->customer->update(['credit_limit_cents' => 10_000]);

    $this->withHeader('Idempotency-Key', 'c')->postJson('/api/v1/orders', orderBody(['BOLT-1' => 10]))
        ->assertCreated()->assertJsonPath('data.status', 'pending_approval');
    expect(stockOf($this->w->products['BOLT-1'], $this->w->ham)->reserved)->toBe(10);
});

it('counts open orders toward the credit limit', function () {
    $this->w->customer->update(['credit_limit_cents' => 15_000]);
    $this->withHeader('Idempotency-Key', 'a')->postJson('/api/v1/orders', orderBody(['BOLT-1' => 10]))->assertJsonPath('data.status', 'confirmed');
    $this->withHeader('Idempotency-Key', 'b')->postJson('/api/v1/orders', orderBody(['BOLT-1' => 4]))->assertJsonPath('data.status', 'pending_approval'); // 11 305 + 4 522 > 15 000
});

it('merges repeated SKUs into one line', function () {
    $res = $this->withHeader('Idempotency-Key', 'm')->postJson('/api/v1/orders', ['lines' => [['sku' => 'BOLT-1', 'qty' => 2], ['sku' => 'BOLT-1', 'qty' => 3]]]);
    $res->assertCreated()->assertJsonCount(1, 'data.lines')->assertJsonPath('data.lines.0.qty', 5);
});

it('needs the orders:write ability', function () {
    actingWithToken($this->w->buyer, ['orders:read']);
    $this->withHeader('Idempotency-Key', 'x')->postJson('/api/v1/orders', orderBody(['BOLT-1' => 1]))
        ->assertForbidden()->assertJsonPath('type', url('/problems/missing-ability'));
});

it('rejects requests without a token', function () {
    app('auth')->forgetGuards();
    $this->withHeader('Authorization', 'Bearer nope')->getJson('/api/v1/products')->assertUnauthorized();
});
