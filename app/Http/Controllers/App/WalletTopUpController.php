<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Wallet\StartWalletTopUp;
use App\Http\Requests\App\Wallet\StoreWalletTopUpRequest;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

class WalletTopUpController extends Controller
{
    public function store(StoreWalletTopUpRequest $request, StartWalletTopUp $startTopUp): Response
    {
        $user = $request->user();

        return Inertia::location($startTopUp->execute($user->currentWorkspace->account, $request->integer('amount'), $user));
    }
}
