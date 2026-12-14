<?php

use App\Models\Customer;
use App\Models\User;

beforeEach(function () {
    $this->w = world();
    actingWithToken($this->w->buyer);
});

it('lists products with the caller\'s prices and stock', function () {
    $res = $this->getJson('/api/v1/products?q=BOLT')->assertOk();

    $res->assertJsonPath('data.0.sku', 'BOLT-1')
        ->assertJsonPath('data.0.list_price_cents', 1000)
        ->assertJsonPath('data.0.price_cents', 950)
        ->assertJsonPath('data.0.available', 80)
        ->assertJsonStructure(['data', 'links', 'meta' => ['next_cursor']]);
});

it('answers 304 when the ETag matches', function () {
    $etag = $this->getJson('/api/v1/products')->assertOk()->headers->get('ETag');
    expect($etag)->toStartWith('W/"');

    $this->withHeader('If-None-Match', $etag)->getJson('/api/v1/products')->assertStatus(304);
});

it('shows a customer only its own orders', function () {
    $this->withHeader('Idempotency-Key', 'o1')->postJson('/api/v1/orders', orderBody(['BOLT-1' => 1]))->assertCreated();
    $orderId = $this->getJson('/api/v1/orders')->assertJsonCount(1, 'data')->json('data.0.id');

    $other = User::factory()->create(['customer_id' => Customer::factory()->create(['price_tier_id' => $this->w->tier->id])->id]);
    actingWithToken($other);

    $this->getJson('/api/v1/orders')->assertJsonCount(0, 'data');
    $this->getJson("/api/v1/orders/{$orderId}")->assertForbidden();
});

it('returns 404 as problem details', function () {
    $this->getJson('/api/v1/products/NOPE')->assertNotFound()->assertJsonPath('status', 404);
});

it('keeps reports for staff with the reports ability', function () {
    $this->getJson('/api/v1/reports/low-stock')->assertForbidden();

    actingWithToken($this->w->staff['accounts']);
    $skus = collect($this->getJson('/api/v1/reports/low-stock')->assertOk()->json('data'))->pluck('sku')->unique()->sort()->values()->all();
    expect($skus)->toBe(['GLOVE-1', 'TAPE-1']); // BOLT-1 has stock above its reorder point everywhere
});

it('echoes or creates a request id', function () {
    expect($this->getJson('/api/v1/products')->headers->get('X-Request-Id'))->toHaveLength(26);
    $this->withHeader('X-Request-Id', 'abc12345-test')->getJson('/api/v1/products')->assertHeader('X-Request-Id', 'abc12345-test');
    $this->withHeader('X-Request-Id', 'bad id!')->getJson('/api/v1/products')->assertHeader('X-Request-Id');
});
