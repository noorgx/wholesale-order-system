<?php

use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Api\V1\InvoiceController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\ReportController;
use App\Http\Middleware\ETag;
use App\Http\Middleware\Idempotency;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware(['auth:sanctum', 'throttle:api'])->group(function () {
    Route::middleware(ETag::class)->group(function () {
        Route::get('products', [CatalogController::class, 'index'])->middleware('abilities:catalog:read');
        Route::get('products/{sku}', [CatalogController::class, 'show'])->middleware('abilities:catalog:read');
        Route::get('orders', [OrderController::class, 'index'])->middleware('abilities:orders:read');
        Route::get('orders/{order}', [OrderController::class, 'show'])->middleware('abilities:orders:read');
        Route::get('invoices', [InvoiceController::class, 'index'])->middleware('abilities:orders:read');
        Route::get('reports/sales', [ReportController::class, 'sales'])->middleware('abilities:reports:read');
        Route::get('reports/low-stock', [ReportController::class, 'lowStock'])->middleware('abilities:reports:read');
        Route::get('reports/receivables', [ReportController::class, 'receivables'])->middleware('abilities:reports:read');
    });

    Route::get('invoices/{number}/pdf', [InvoiceController::class, 'pdf'])->middleware('abilities:orders:read');

    Route::post('orders', [OrderController::class, 'store'])
        ->middleware(['abilities:orders:write', Idempotency::class, 'throttle:orders']);
    Route::post('orders/{order}/cancel', [OrderController::class, 'cancel'])
        ->middleware(['abilities:orders:write', Idempotency::class.':optional']);
    Route::post('orders/{order}/transitions', [OrderController::class, 'transition'])
        ->middleware(['abilities:fulfilment', Idempotency::class.':optional']);
});
