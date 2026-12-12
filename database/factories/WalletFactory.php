<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Account;
use App\Models\Wallet;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Wallet>
 */
class WalletFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'account_id' => Account::factory(),
            'balance_micros' => 0,
        ];
    }

    /**
     * Every account gets its wallet when it is created, so the factory
     * configures that wallet instead of adding a second one.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function newModel(array $attributes = []): Wallet
    {
        $wallet = Wallet::query()->firstWhere('account_id', data_get($attributes, 'account_id'));

        if (blank($wallet)) {
            return parent::newModel($attributes);
        }

        return $wallet->forceFill($attributes);
    }

    public function withBalance(int $balanceMicros): static
    {
        return $this->state(['balance_micros' => $balanceMicros]);
    }

    public function autoTopUp(int $thresholdMicros, int $amountMicros, ?int $monthlyLimitMicros = null): static
    {
        return $this->state([
            'auto_top_up_enabled' => true,
            'auto_top_up_threshold_micros' => $thresholdMicros,
            'auto_top_up_amount_micros' => $amountMicros,
            'auto_top_up_monthly_limit_micros' => $monthlyLimitMicros,
        ]);
    }

    public function withSavedCard(string $paymentMethodId = 'pm_card_visa'): static
    {
        return $this->state(['auto_top_up_payment_method_id' => $paymentMethodId]);
    }
}
