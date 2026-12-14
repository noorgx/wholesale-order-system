<?php

use App\Application\Ordering\PlaceOrder;
use App\Application\Ordering\PlaceOrderData;
use App\Application\Ordering\PlaceOrderLine;
use App\Application\Ordering\TransitionOrder;
use App\Jobs\GenerateInvoicePdf;
use App\Models\Customer;
use App\Models\Invoice;
use App\Models\User;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Storage::fake('invoices');
    $this->w = world();
    $move = app(TransitionOrder::class);
    $order = app(PlaceOrder::class)->handle(new PlaceOrderData($this->w->customer->id, $this->w->buyer->id, [new PlaceOrderLine('GLOVE-1', 2)]));
    $move->ship($move->startPicking($order, null), null);
    $this->invoice = Invoice::query()->firstOrFail();
});

it('lists invoices in the portal and downloads the PDF', function () {
    $this->actingAs($this->w->buyer)->get('/invoices')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('portal/Invoices')->where('invoices.data.0.number', $this->invoice->number));

    $this->get('/invoices/'.$this->invoice->number.'/pdf')
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

it('downloads the PDF over the API, or answers 202 while it is made', function () {
    actingWithToken($this->w->buyer);
    $this->get('/api/v1/invoices/'.$this->invoice->number.'/pdf')->assertOk();

    Queue::fake();
    $this->invoice->update(['pdf_path' => null]);
    $this->getJson('/api/v1/invoices/'.$this->invoice->number.'/pdf')->assertStatus(202)->assertHeader('Retry-After', '5');
    Queue::assertPushed(GenerateInvoicePdf::class);
});

it('hides another customer\'s invoice', function () {
    $other = User::factory()->create(['customer_id' => Customer::factory()->create(['price_tier_id' => $this->w->tier->id])->id]);
    actingWithToken($other);

    $this->getJson('/api/v1/invoices/'.$this->invoice->number.'/pdf')->assertForbidden();
});

it('lists and revokes API tokens', function () {
    $this->w->buyer->createToken('ERP', ['orders:read']);
    $this->actingAs($this->w->buyer)->get('/settings/api-tokens')
        ->assertInertia(fn (Assert $page) => $page->component('settings/ApiTokens')->has('tokens', 1));

    $id = $this->w->buyer->tokens()->value('id');
    $this->delete('/settings/api-tokens/'.$id)->assertRedirect();
    expect($this->w->buyer->tokens()->count())->toBe(0);
});
