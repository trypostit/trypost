<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Wallet\UpdateWalletAutoTopUp;
use App\Http\Requests\App\Wallet\UpdateWalletAutoTopUpRequest;
use Illuminate\Http\RedirectResponse;

class WalletAutoTopUpController extends Controller
{
    public function update(UpdateWalletAutoTopUpRequest $request, UpdateWalletAutoTopUp $updateWalletAutoTopUp): RedirectResponse
    {
        $wallet = $request->user()->account->wallet;

        if (! $request->boolean('enabled')) {
            $updateWalletAutoTopUp->disable($wallet);

            return back();
        }

        $updateWalletAutoTopUp->enable($wallet, $request->thresholdMicros(), $request->amountMicros(), $request->monthlyLimitMicros());

        return back();
    }
}
