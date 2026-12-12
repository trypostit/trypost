<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Enums\Billing\Currency;
use App\Models\Account;
use App\Models\Invoice;
use Illuminate\Support\Facades\Cache;
use Stripe\Customer as StripeCustomer;

class ResolveWalletTopUpCurrency
{
    private const int CUSTOMER_CURRENCY_CACHE_DAYS = 7;

    public function execute(Account $account, ?StripeCustomer $customer = null): Currency
    {
        $invoice = Invoice::query()->whereBelongsTo($account)->paid()->latest('paid_at')->first();

        if (filled($invoice)) {
            return $invoice->currency;
        }

        if (filled($customer)) {
            return self::currencyOf($customer);
        }

        if (! $account->hasStripeId()) {
            return Currency::Usd;
        }

        return Currency::from(Cache::remember(
            "wallet:top-up-currency:{$account->id}",
            now()->addDays(self::CUSTOMER_CURRENCY_CACHE_DAYS),
            fn (): string => self::currencyOf($account->asStripeCustomer())->value,
        ));
    }

    private static function currencyOf(StripeCustomer $customer): Currency
    {
        return Currency::tryFrom((string) $customer->currency) ?? Currency::Usd;
    }
}
