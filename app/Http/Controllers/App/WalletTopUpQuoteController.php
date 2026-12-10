<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Wallet\ResolveTopUpCurrency;
use App\Enums\Billing\Currency;
use App\Http\Requests\App\Wallet\ShowWalletTopUpQuoteRequest;
use App\Http\Resources\App\WalletTopUpQuoteResource;
use App\Support\Wallet\UsdBrlRate;

class WalletTopUpQuoteController extends Controller
{
    public function show(ShowWalletTopUpQuoteRequest $request, ResolveTopUpCurrency $resolveCurrency): WalletTopUpQuoteResource
    {
        $account = $request->user()->account;
        $currency = rescue(fn (): Currency => $resolveCurrency->execute($account), Currency::Usd, report: false);

        return new WalletTopUpQuoteResource([
            'currency' => $currency,
            'rate' => rescue(fn (): ?float => UsdBrlRate::for($currency), null, report: false),
        ]);
    }
}
