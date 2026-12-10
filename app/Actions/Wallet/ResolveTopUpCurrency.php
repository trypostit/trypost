<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Enums\Billing\Currency;
use App\Models\Account;
use App\Models\Invoice;
use Stripe\Customer as StripeCustomer;

class ResolveTopUpCurrency
{
    public function execute(Account $account, ?StripeCustomer $customer = null): Currency
    {
        $invoice = Invoice::query()->whereBelongsTo($account)->paid()->latest('paid_at')->first();

        if (filled($invoice)) {
            return $invoice->currency;
        }

        if (blank($customer) && ! $account->hasStripeId()) {
            return Currency::Usd;
        }

        $customer ??= $account->asStripeCustomer();

        return Currency::tryFrom((string) $customer->currency) ?? Currency::Usd;
    }
}
