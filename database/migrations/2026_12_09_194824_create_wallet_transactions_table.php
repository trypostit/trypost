<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallet_transactions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('wallet_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('workspace_id')->nullable()->constrained()->nullOnDelete();
            $table->string('type');
            $table->string('operation')->nullable();
            $table->integer('quantity')->default(1);
            $table->bigInteger('unit_price_micros')->nullable();
            $table->bigInteger('amount_micros');
            $table->bigInteger('balance_after_micros');
            $table->nullableUuidMorphs('chargeable');
            $table->uuid('refunded_transaction_id')->nullable();
            $table->string('idempotency_key')->nullable();
            $table->unsignedSmallInteger('attempt')->default(1);
            $table->string('stripe_payment_intent_id')->nullable()->unique();
            $table->string('reversed_payment_intent_id')->nullable()->index();
            $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('meta')->nullable();
            $table->unsignedSmallInteger('segment')->nullable();
            $table->string('x_post_id')->nullable();
            $table->timestamp('unconfirmed_at')->nullable();
            $table->timestamp('confirmed_missing_at')->nullable();
            $table->timestamp('resent_at')->nullable();
            $table->timestamp('settled_at')->nullable();
            $table->timestamp('created_at')->nullable();

            $table->unique(['idempotency_key', 'attempt']);
            $table->index(['wallet_id', 'created_at']);
            $table->index('refunded_transaction_id');
            $table->index(['type', 'settled_at', 'created_at']);
            $table->index(['operation', 'created_at']);
        });

        Schema::table('wallet_transactions', function (Blueprint $table): void {
            $table->foreign('refunded_transaction_id')->references('id')->on('wallet_transactions')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallet_transactions');
    }
};
