<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_levels', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained();
            $t->foreignId('warehouse_id')->constrained();
            // Signed so report math (available - reorder point) can go negative; CHECKs keep the real values >= 0.
            $t->integer('on_hand')->default(0);
            $t->integer('reserved')->default(0);
            $t->integer('reorder_point')->default(0);
            $t->timestamps();
            $t->unique(['product_id', 'warehouse_id']);
            $t->index(['warehouse_id', 'product_id']);
        });

        if (DB::getDriverName() === 'mysql') {
            // Last line of defence: the database refuses an oversell even if code is wrong.
            DB::statement('ALTER TABLE stock_levels ADD CONSTRAINT stock_reserved_le_on_hand CHECK (reserved <= on_hand)');
            DB::statement('ALTER TABLE stock_levels ADD CONSTRAINT stock_non_negative CHECK (reserved >= 0 AND on_hand >= 0 AND reorder_point >= 0)');
        }

        Schema::create('stock_movements', function (Blueprint $t) {
            $t->id();
            $t->foreignId('product_id')->constrained();
            $t->foreignId('warehouse_id')->constrained();
            $t->string('type', 16); // receipt, adjust, reserve, release, ship
            $t->integer('on_hand_delta')->default(0);
            $t->integer('reserved_delta')->default(0);
            $t->foreignId('order_id')->nullable();
            $t->foreignId('user_id')->nullable();
            $t->string('note')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['product_id', 'created_at']);
            $t->index('order_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('stock_levels');
    }
};
