<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Wallet\StartWalletTopUp;
use App\Exceptions\Wallet\ExchangeRateUnavailableException;
use App\Http\Requests\App\Wallet\StoreWalletTopUpRequest;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class WalletTopUpController extends Controller
{
    public function store(StoreWalletTopUpRequest $request, StartWalletTopUp $startTopUp): Response
    {
        $user = $request->user();

        try {
            $checkoutUrl = $startTopUp->execute($user->account, $request->integer('amount'), $user);
        } catch (ExchangeRateUnavailableException) {
            throw ValidationException::withMessages(['amount' => __('billing.wallet.add_funds.rate_unavailable')]);
        }

        return Inertia::location($checkoutUrl);
    }
}
