<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('price_tiers', function (Blueprint $t) {
            $t->id();
            $t->string('name')->unique();
            $t->unsignedSmallInteger('discount_bps')->default(0);
            $t->timestamps();
        });

        Schema::create('warehouses', function (Blueprint $t) {
            $t->id();
            $t->string('code', 16)->unique();
            $t->string('name');
            $t->timestamps();
        });

        Schema::create('products', function (Blueprint $t) {
            $t->id();
            $t->string('sku', 64)->unique();
            $t->string('name');
            $t->text('description')->nullable();
            $t->string('category', 64)->index();
            $t->string('unit', 16)->default('each');
            $t->unsignedBigInteger('list_price_cents');
            $t->unsignedSmallInteger('tax_rate_bps')->default(1900);
            $t->boolean('active')->default(true);
            $t->timestamps();
            $t->softDeletes();
            $t->index(['active', 'category', 'name']);
        });

        Schema::create('volume_breaks', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained()->cascadeOnDelete();
            $t->foreignId('price_tier_id')->constrained()->cascadeOnDelete();
            $t->unsignedInteger('min_qty');
            $t->unsignedBigInteger('unit_price_cents');
            $t->timestamps();
            $t->unique(['product_id', 'price_tier_id', 'min_qty']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('volume_breaks');
        Schema::dropIfExists('products');
        Schema::dropIfExists('warehouses');
        Schema::dropIfExists('price_tiers');
    }
};
