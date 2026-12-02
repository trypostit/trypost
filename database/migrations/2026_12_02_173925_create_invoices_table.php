<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoices', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('account_id')->nullable()->constrained()->nullOnDelete();
            $table->string('stripe_id')->unique();
            $table->string('stripe_customer_id')->index();
            $table->string('stripe_subscription_id')->nullable()->index();
            $table->string('number')->nullable();
            $table->string('status');
            $table->string('billing_reason')->nullable();
            $table->foreignUuid('plan_id')->nullable()->constrained()->nullOnDelete();
            $table->string('stripe_price_id')->nullable();
            $table->string('interval')->nullable();
            $table->foreignUuid('offer_id')->nullable()->constrained()->nullOnDelete();
            $table->string('currency', 3);
            $table->bigInteger('subtotal');
            $table->bigInteger('discount_amount')->default(0);
            $table->bigInteger('total');
            $table->bigInteger('amount_due');
            $table->bigInteger('amount_paid');
            $table->bigInteger('amount_remaining');
            $table->bigInteger('amount_refunded')->default(0);
            $table->decimal('usd_rate', 18, 10)->nullable();
            $table->bigInteger('discount_usd')->nullable();
            $table->bigInteger('amount_paid_usd')->nullable();
            $table->bigInteger('amount_refunded_usd')->nullable();
            $table->string('settlement_currency', 3)->nullable();
            $table->decimal('stripe_exchange_rate', 18, 10)->nullable();
            $table->bigInteger('fee')->nullable();
            $table->bigInteger('net')->nullable();
            $table->bigInteger('fee_usd')->nullable();
            $table->bigInteger('net_usd')->nullable();
            $table->string('customer_country', 2)->nullable();
            $table->string('card_brand')->nullable();
            $table->string('card_country', 2)->nullable();
            $table->text('hosted_invoice_url')->nullable();
            $table->text('invoice_pdf')->nullable();
            $table->timestamp('period_start')->nullable();
            $table->timestamp('period_end')->nullable();
            $table->timestamp('finalized_at')->nullable();
            $table->timestamp('paid_at')->nullable()->index();
            $table->timestamp('refunded_at')->nullable()->index();
            $table->timestamp('voided_at')->nullable();
            $table->timestamp('marked_uncollectible_at')->nullable();
            $table->timestamp('stripe_created_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('invoices');
    }
};
