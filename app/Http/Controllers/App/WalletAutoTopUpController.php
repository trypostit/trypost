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
        $updateWalletAutoTopUp->execute(
            $request->user()->account->wallet,
            $request->boolean('enabled'),
            $request->microsFromDollars('threshold'),
            $request->microsFromDollars('amount'),
            $request->microsFromDollars('monthly_limit'),
        );

        return back();
    }
}
