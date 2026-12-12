<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('wallets', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('account_id')->unique()->constrained()->cascadeOnDelete();
            $table->bigInteger('balance_micros')->default(0);
            $table->boolean('auto_top_up_enabled')->default(false);
            $table->bigInteger('auto_top_up_threshold_micros')->nullable();
            $table->bigInteger('auto_top_up_amount_micros')->nullable();
            $table->bigInteger('auto_top_up_monthly_limit_micros')->nullable();
            $table->string('auto_top_up_payment_method_id')->nullable();
            $table->string('auto_top_up_currency', 3)->nullable();
            $table->string('auto_top_up_pending_payment_intent_id')->nullable();
            $table->timestamp('auto_top_up_pending_at')->nullable();
            $table->bigInteger('auto_top_up_pending_amount_micros')->nullable();
            $table->json('auto_top_up_pending_payment')->nullable();
            $table->timestamp('auto_top_up_failed_at')->nullable();
            $table->timestamp('low_balance_notified_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallets');
    }
};
