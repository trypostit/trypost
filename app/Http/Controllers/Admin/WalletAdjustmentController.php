<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\Wallet\AdjustWallet;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Wallet\StoreWalletAdjustmentRequest;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

class WalletAdjustmentController extends Controller
{
    public function store(StoreWalletAdjustmentRequest $request, User $user, AdjustWallet $adjustWallet): RedirectResponse
    {
        abort_if(blank($user->account), Response::HTTP_NOT_FOUND);

        $adjustWallet->execute($request->user(), $user->account, $request->amountMicros(), $request->validated('reason'), $request->validated('idempotency_key'));

        return back();
    }
}
