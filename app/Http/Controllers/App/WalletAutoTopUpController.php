<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Wallet\UpdateAutoTopUp;
use App\Http\Requests\App\Wallet\UpdateWalletAutoTopUpRequest;
use Illuminate\Http\RedirectResponse;

class WalletAutoTopUpController extends Controller
{
    public function update(UpdateWalletAutoTopUpRequest $request, UpdateAutoTopUp $updateAutoTopUp): RedirectResponse
    {
        $updateAutoTopUp->execute(
            $request->user()->account->walletOrCreate(),
            $request->boolean('enabled'),
            $request->microsFromDollars('threshold'),
            $request->microsFromDollars('amount'),
            $request->microsFromDollars('monthly_limit'),
        );

        return back();
    }
}
