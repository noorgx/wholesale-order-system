<?php

use App\Http\Controllers\Portal\ApiTokenController;
use App\Http\Controllers\Portal\CatalogController;
use App\Http\Controllers\Portal\InvoiceController;
use App\Http\Controllers\Portal\OrderController;
use App\Http\Middleware\EnsureCustomer;
use App\Http\Middleware\Idempotency;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/catalog')->name('home');

Route::middleware(['auth', 'verified', EnsureCustomer::class])->name('portal.')->group(function () {
    Route::get('catalog', [CatalogController::class, 'index'])->name('catalog');
    Route::get('cart', [OrderController::class, 'create'])->name('cart');
    Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
    Route::post('orders', [OrderController::class, 'store'])->middleware([Idempotency::class, 'throttle:orders'])->name('orders.store');
    Route::get('orders/{order}', [OrderController::class, 'show'])->name('orders.show');
    Route::post('orders/{order}/cancel', [OrderController::class, 'cancel'])->name('orders.cancel');
    Route::get('invoices', [InvoiceController::class, 'index'])->name('invoices.index');
    Route::get('invoices/{number}/pdf', [InvoiceController::class, 'download'])->name('invoices.pdf');
    Route::get('settings/api-tokens', [ApiTokenController::class, 'index'])->name('tokens.index');
    Route::post('settings/api-tokens', [ApiTokenController::class, 'store'])->name('tokens.store');
    Route::delete('settings/api-tokens/{token}', [ApiTokenController::class, 'destroy'])->name('tokens.destroy');
});

Route::redirect('dashboard', '/catalog')->name('dashboard');

require __DIR__.'/settings.php';
