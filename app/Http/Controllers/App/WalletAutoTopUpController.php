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
            $request->user()->currentWorkspace->account->walletOrCreate(),
            $request->boolean('enabled'),
            $request->micros('threshold'),
            $request->micros('amount'),
            $request->micros('monthly_limit'),
        );

        return back();
    }
}
