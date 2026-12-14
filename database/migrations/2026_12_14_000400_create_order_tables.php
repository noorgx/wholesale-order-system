<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $t) {
            $t->id();
            $t->ulid('public_id')->unique();
            $t->foreignId('customer_id')->constrained();
            $t->foreignId('placed_by_id')->constrained('users');
            $t->string('status', 24);
            $t->string('po_number', 64)->nullable();
            $t->text('notes')->nullable();
            $t->unsignedBigInteger('subtotal_cents');
            $t->unsignedBigInteger('discount_cents');
            $t->unsignedBigInteger('tax_cents');
            $t->unsignedBigInteger('total_cents');
            $t->unsignedInteger('version')->default(1);
            $t->timestamp('placed_at');
            $t->timestamp('shipped_at')->nullable();
            $t->timestamp('cancelled_at')->nullable();
            $t->timestamps();
            $t->index(['customer_id', 'id']);
            $t->index(['customer_id', 'status']);
            $t->index(['status', 'placed_at']);
            $t->index('placed_at');
        });

        Schema::create('order_lines', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->foreignId('product_id')->constrained();
            $t->string('sku', 64);
            $t->string('name');
            $t->unsignedInteger('qty');
            $t->unsignedBigInteger('list_unit_cents');
            $t->unsignedBigInteger('unit_cents');
            $t->unsignedBigInteger('net_cents');
            $t->unsignedSmallInteger('tax_rate_bps');
            $t->unsignedBigInteger('tax_cents');
            $t->string('price_rule', 32);
            $t->index('product_id');
        });

        Schema::create('order_allocations', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_line_id')->constrained()->cascadeOnDelete();
            $t->foreignId('stock_level_id')->constrained();
            $t->unsignedInteger('qty');
        });

        Schema::create('order_status_history', function (Blueprint $t) {
            $t->id();
            $t->foreignId('order_id')->constrained()->cascadeOnDelete();
            $t->string('from_status', 24)->nullable();
            $t->string('to_status', 24);
            $t->foreignId('user_id')->nullable();
            $t->string('reason')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['order_id', 'id']);
        });

        Schema::create('idempotency_keys', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id');
            $t->string('key', 128);
            $t->char('request_hash', 64);
            $t->unsignedSmallInteger('status')->nullable();
            $t->mediumText('response')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->unique(['user_id', 'key']);
            $t->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('idempotency_keys');
        Schema::dropIfExists('order_status_history');
        Schema::dropIfExists('order_allocations');
        Schema::dropIfExists('order_lines');
        Schema::dropIfExists('orders');
    }
};
