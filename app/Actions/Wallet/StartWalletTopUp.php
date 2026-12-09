<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Enums\Wallet\WalletTransactionType;
use App\Models\Account;
use App\Models\User;
use App\Support\Wallet\Micros;
use App\Support\Wallet\WalletStripeMetadata;
use Laravel\Cashier\Cashier;

class StartWalletTopUp
{
    public function execute(Account $account, int $dollars, User $actor): string
    {
        $amountMicros = Micros::fromDollars($dollars);
        $metadata = WalletStripeMetadata::for($account->id, $amountMicros, WalletTransactionType::TopUp, $actor->id);
        $returnUrl = route('app.billing.index', ['tab' => 'balance']);

        $session = Cashier::stripe()->checkout->sessions->create([
            'customer' => $account->createOrGetStripeCustomer()->id,
            'mode' => 'payment',
            'payment_method_types' => ['card'],
            'currency' => WalletStripeMetadata::DOLLARS,
            'line_items' => [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => WalletStripeMetadata::DOLLARS,
                    'unit_amount' => Micros::toCents($amountMicros),
                    'product_data' => ['name' => __('billing.wallet.checkout_item')],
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
