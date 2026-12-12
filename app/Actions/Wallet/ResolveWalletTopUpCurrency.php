<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Enums\Billing\Currency;
use App\Models\Account;
use App\Models\Invoice;
use Stripe\Customer as StripeCustomer;

class ResolveWalletTopUpCurrency
{
    public function execute(Account $account, StripeCustomer $customer): Currency
    {
        $invoice = Invoice::query()->whereBelongsTo($account)->paid()->latest('paid_at')->first();

        if (filled($invoice)) {
            return $invoice->currency;
        }

        return self::currencyOf($customer);
    }

    private static function currencyOf(StripeCustomer $customer): Currency
    {
        return Currency::tryFrom((string) $customer->currency) ?? Currency::Usd;
    }
}
