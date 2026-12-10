<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Wallet\ResolveTopUpCurrency;
use App\Enums\Billing\Currency;
use App\Http\Resources\App\WalletTopUpQuoteResource;
use App\Support\Wallet\UsdBrlRate;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class WalletTopUpQuoteController extends Controller
{
    public function show(Request $request, ResolveTopUpCurrency $resolveCurrency): WalletTopUpQuoteResource
    {
        $account = $request->user()->account;

        $this->authorize('manageBilling', $account);
        abort_unless($account->canFundWallet(), Response::HTTP_FORBIDDEN);

        $currency = rescue(fn (): Currency => $resolveCurrency->execute($account), Currency::Usd, report: false);

        return new WalletTopUpQuoteResource([
            'currency' => $currency,
            'rate' => rescue(fn (): ?float => UsdBrlRate::for($currency), null, report: false),
        ]);
    }
}
