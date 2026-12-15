<?php

use App\Models\Order;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->w = world();
});

it('sends guests to the login page', function () {
    $this->get('/catalog')->assertRedirect('/login');
});

it('sends staff to the admin panel', function () {
    $this->actingAs($this->w->staff['sales'])->get('/catalog')->assertRedirect('/admin');
});

it('shows the catalog with tier prices', function () {
    $this->actingAs($this->w->buyer)->get('/catalog?q=BOLT')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('portal/Catalog')
            ->where('tier.name', 'Silver')
            ->where('products.data.0.sku', 'BOLT-1')
            ->where('products.data.0.price_cents', 950));
});

it('places an order from the cart once, even when submitted twice', function () {
    $this->actingAs($this->w->buyer);
    $body = orderBody(['BOLT-1' => 3]);

    $first = $this->withHeader('Idempotency-Key', 'cart-1')->post('/orders', $body);
    $order = Order::query()->firstOrFail();
    $first->assertRedirect('/orders/'.$order->public_id);

    $this->withHeader('Idempotency-Key', 'cart-1')->post('/orders', $body);
    expect(Order::query()->count())->toBe(1);
});

it('shows stock shortages as a form error', function () {
    $this->actingAs($this->w->buyer)
        ->from('/cart')
        ->withHeader('Idempotency-Key', 'cart-2')
        ->post('/orders', orderBody(['TAPE-1' => 50]))
        ->assertRedirect('/cart')
        ->assertSessionHasErrors(['lines']);
});

it('shows an order with its timeline and lets the buyer cancel it', function () {
    $this->actingAs($this->w->buyer)->withHeader('Idempotency-Key', 'c3')->post('/orders', orderBody(['BOLT-1' => 2]));
    $order = Order::query()->firstOrFail();

    $this->get('/orders/'.$order->public_id)->assertInertia(fn (Assert $page) => $page
        ->component('portal/OrderShow')
        ->where('order.number', $order->number)
        ->where('order.lines.0.sku', 'BOLT-1')
        ->where('order.lines.0.qty', 2)
        ->where('canCancel', true)
        ->has('history', 1));

    $this->post('/orders/'.$order->public_id.'/cancel', ['reason' => 'test', 'version' => 1])->assertRedirect();
    expect($order->refresh()->status->value)->toBe('cancelled');
});

it('creates an API token shown once', function () {
    $this->actingAs($this->w->buyer)
        ->post('/settings/api-tokens', ['name' => 'ERP', 'abilities' => ['orders:read']])
        ->assertRedirect();

    expect($this->w->buyer->tokens()->count())->toBe(1)
        ->and($this->w->buyer->tokens()->first()->abilities)->toBe(['orders:read']);
});

it('keeps buyers out of the admin panel', function () {
    $this->actingAs($this->w->buyer)->get('/admin')->assertForbidden();
});

it('opens the admin pages for staff', function (string $role, string $path) {
    $this->actingAs($this->w->staff[$role])->get($path)->assertOk();
})->with([
    ['admin', '/admin'],
    ['sales', '/admin/orders'],
    ['sales', '/admin/customers'],
    ['sales', '/admin/products'],
    ['warehouse', '/admin/stock-levels'],
    ['accounts', '/admin/invoices'],
    ['admin', '/admin/webhook-deliveries'],
]);

it('hides admin pages a role may not use', function () {
    $this->actingAs($this->w->staff['warehouse'])->get('/admin/invoices')->assertForbidden();
});
