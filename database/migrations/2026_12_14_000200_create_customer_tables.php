<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customers', function (Blueprint $t) {
            $t->id();
            $t->string('name');
            $t->string('vat_number', 32)->nullable();
            $t->string('email');
            $t->text('billing_address');
            $t->foreignId('price_tier_id')->constrained();
            $t->foreignId('default_warehouse_id')->nullable()->constrained('warehouses');
            $t->unsignedBigInteger('credit_limit_cents')->default(0);
            $t->unsignedSmallInteger('payment_terms_days')->default(30);
            $t->string('webhook_url')->nullable();
            $t->text('webhook_secret')->nullable(); // encrypted cast
            $t->timestamps();
            $t->softDeletes();
        });

        Schema::table('users', function (Blueprint $t) {
            $t->foreignId('customer_id')->nullable()->after('id')->constrained()->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropConstrainedForeignId('customer_id'));
        Schema::dropIfExists('customers');
    }
};
