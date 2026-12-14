<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_sequences', function (Blueprint $t) {
            $t->unsignedSmallInteger('year')->primary();
            $t->unsignedInteger('last_number')->default(0);
        });

        Schema::create('invoices', function (Blueprint $t) {
            $t->id();
            $t->string('number', 32)->unique();
            $t->foreignId('order_id')->unique()->constrained();
            $t->foreignId('customer_id')->constrained();
            $t->string('status', 16); // issued, paid, void
            $t->unsignedBigInteger('total_cents');
            $t->date('issued_on');
            $t->date('due_on');
            $t->timestamp('paid_at')->nullable();
            $t->string('pdf_path')->nullable();
            $t->timestamps();
            $t->index(['customer_id', 'status']);
            $t->index(['status', 'due_on']);
        });

        Schema::create('outbox_messages', function (Blueprint $t) {
            $t->ulid('id')->primary();
            $t->string('type', 64);
            $t->string('aggregate_type', 32);
            $t->unsignedBigInteger('aggregate_id');
            $t->json('payload');
            $t->timestamp('created_at', 6)->useCurrent();
            $t->timestamp('dispatched_at', 6)->nullable();
            $t->index(['dispatched_at', 'created_at']);
        });

        Schema::create('webhook_deliveries', function (Blueprint $t) {
            $t->id();
            $t->char('outbox_id', 26);
            $t->foreignId('customer_id')->constrained();
            $t->string('event', 64);
            $t->string('status', 16); // pending, delivered, failed, dead
            $t->unsignedSmallInteger('attempts')->default(0);
            $t->unsignedSmallInteger('last_http_status')->nullable();
            $t->string('last_error', 512)->nullable();
            $t->timestamp('delivered_at')->nullable();
            $t->timestamps();
            $t->unique(['outbox_id', 'customer_id']);
            $t->index(['status', 'updated_at']);
        });

        Schema::create('audit_log', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->nullable();
            $t->string('action', 32);
            $t->string('subject_type', 64);
            $t->unsignedBigInteger('subject_id');
            $t->json('changes')->nullable();
            $t->timestamp('created_at')->useCurrent();
            $t->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_log');
        Schema::dropIfExists('webhook_deliveries');
        Schema::dropIfExists('outbox_messages');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('invoice_sequences');
    }
};
