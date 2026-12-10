<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Enums\Wallet\WalletTransactionType;
use App\Exceptions\Wallet\ExchangeRateUnavailableException;
use App\Models\Account;
use App\Models\User;
use App\Support\Wallet\Micros;
use App\Support\Wallet\TopUpCharge;
use App\Support\Wallet\UsdBrlRate;
use App\Support\Wallet\WalletStripeMetadata;
use Illuminate\Support\Number;
use Laravel\Cashier\Cashier;

class StartWalletTopUp
{
    public function __construct(private ResolveTopUpCurrency $resolveCurrency) {}

    /**
     * @throws ExchangeRateUnavailableException
     */
    public function execute(Account $account, int $dollars, User $actor): string
    {
        $customer = $account->createOrGetStripeCustomer();
        $amountMicros = Micros::fromDollars($dollars);
        $currency = $this->resolveCurrency->execute($account, $customer);
        $charge = TopUpCharge::quote($amountMicros, $currency, UsdBrlRate::for($currency));
        $metadata = WalletStripeMetadata::for($account->id, $amountMicros, WalletTransactionType::TopUp, $actor->id, $charge);
        $returnUrl = route('app.billing.index', ['tab' => 'balance']);

        $session = Cashier::stripe()->checkout->sessions->create([
            'customer' => $customer->id,
            'mode' => 'payment',
            'payment_method_types' => ['card'],
            'currency' => $charge->currency->value,
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => $charge->currency->value,
                    'unit_amount' => $charge->amount,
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
