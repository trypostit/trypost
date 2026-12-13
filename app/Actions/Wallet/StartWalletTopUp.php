<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Dto\Wallet\TopUpPayment;
use App\Enums\Wallet\TransactionType;
use App\Exceptions\Wallet\ExchangeRateUnavailableException;
use App\Models\Account;
use App\Models\User;
use App\Services\Wallet\ExchangeRate;
use App\Support\Wallet\Micros;
use App\Support\Wallet\WalletBilling;
use App\Support\Wallet\WalletStripeMetadata;
use Illuminate\Support\Number;
use Laravel\Cashier\Cashier;

class StartWalletTopUp
{
    public function __construct(private ResolveWalletTopUpCurrency $resolveCurrency) {}

    /**
     * @throws ExchangeRateUnavailableException
     */
    public function execute(Account $account, int $dollars, User $actor): string
    {
        $customer = $account->createOrGetStripeCustomer();
        $amountMicros = Micros::fromDollars($dollars);
        $currency = $this->resolveCurrency->execute($account, $customer);
        $payment = TopUpPayment::quote($amountMicros, $currency, ExchangeRate::fromDollars($currency));
        $metadata = WalletStripeMetadata::for($account->id, $amountMicros, TransactionType::TopUp, $actor->id, $payment);
        $returnUrl = WalletBilling::balanceTabUrl();

        $session = Cashier::stripe()->checkout->sessions->create([
            'customer' => $customer->id,
            'mode' => 'payment',
            'payment_method_types' => ['card'],
            'currency' => $payment->currency->value,
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => $payment->currency->value,
                    'unit_amount' => $payment->amountMinorUnits,
                    'product_data' => ['name' => __('billing.wallet.checkout_item', [
                        'amount' => Number::format($dollars, precision: 2, locale: app()->getLocale()),
                    ])],
                ],
            ]],
            'payment_intent_data' => [
                'setup_future_usage' => 'off_session',
                'metadata' => $metadata,
            ],
            'metadata' => $metadata,
            'success_url' => $returnUrl,
            'cancel_url' => $returnUrl,
        ]);

        return $session->url;
    }
}
