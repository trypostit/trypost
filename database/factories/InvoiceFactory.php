<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Billing\Currency;
use App\Enums\Invoice\BillingReason;
use App\Enums\Invoice\Kind;
use App\Enums\Invoice\Status;
use App\Models\Account;
use App\Models\Invoice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'account_id' => Account::factory(),
            'stripe_id' => 'in_'.fake()->unique()->bothify('????????????????'),
            'stripe_customer_id' => 'cus_'.fake()->bothify('??????????????'),
            'stripe_subscription_id' => 'sub_'.fake()->bothify('??????????????'),
            'number' => fake()->bothify('????????-####'),
            'status' => Status::Paid,
            'kind' => Kind::Subscription,
            'billing_reason' => BillingReason::SubscriptionCycle,
            'currency' => Currency::Usd,
            'subtotal' => 1900,
            'total' => 1900,
            'amount_due' => 1900,
            'amount_paid' => 1900,
            'amount_remaining' => 0,
            'amount_refunded' => 0,
            'usd_rate' => 1.0,
            'amount_paid_usd' => 1900,
            'amount_refunded_usd' => 0,
            'paid_at' => now(),
            'stripe_created_at' => now(),
        ];
    }

    public function wallet(): static
    {
        return $this->state([
            'kind' => Kind::Wallet,
            'stripe_subscription_id' => null,
            'billing_reason' => BillingReason::Manual,
            'subtotal' => 2500,
            'total' => 2500,
            'amount_due' => 2500,
            'amount_paid' => 2500,
            'amount_paid_usd' => 2500,
        ]);
    }

    public function inBrl(int $amountPaid, float $usdRate): static
    {
        return $this->state([
            'currency' => Currency::Brl,
            'subtotal' => $amountPaid,
            'total' => $amountPaid,
            'amount_due' => $amountPaid,
            'amount_paid' => $amountPaid,
            'usd_rate' => $usdRate,
            'amount_paid_usd' => (int) round($amountPaid * $usdRate),
        ]);
    }

    public function refunded(int $amountUsd): static
    {
        return $this->state([
            'amount_refunded' => $amountUsd,
            'amount_refunded_usd' => $amountUsd,
            'refunded_at' => now(),
        ]);
    }
}
