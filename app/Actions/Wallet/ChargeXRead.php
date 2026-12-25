<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Enums\Wallet\ChargeOutcome;
use App\Enums\Wallet\Operation;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Models\SocialAccount;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\Wallet\WalletLock;
use App\Support\Wallet\XBilledResources;
use Illuminate\Database\Eloquent\Model;

class ChargeXRead
{
    public function __construct(
        private ChargeWallet $chargeWallet,
        private SettleWalletCharge $settleWalletCharge,
    ) {}

    /**
     * @throws InsufficientBalanceException
     */
    public function hold(SocialAccount $account, Operation $operation, int $quantity, Model $chargeable): ?WalletTransaction
    {
        return $this->chargeWallet->execute(
            $account->workspace->account,
            $operation,
            $quantity,
            $chargeable,
            $account->workspace,
        );
    }

    /**
     * Keeps only the resources X returned that this wallet has not paid for
     * today (X bills a resource once per UTC day, whoever reads it). The
     * claim and the settlement share one wallet lock, so ids are never left
     * claimed for a read that was refunded.
     *
     * @param  list<string>  $resourceIds
     */
    public function settleOnResources(?WalletTransaction $charge, string $resourceType, array $resourceIds): void
    {
        if (blank($charge)) {
            return;
        }

        WalletLock::run($charge->wallet_id, function (Wallet $wallet) use ($charge, $resourceType, $resourceIds): void {
            $billable = collect($resourceIds)->unique()->take($charge->quantity)->values()->all();
            $unbilledCount = collect(XBilledResources::claimUnbilled($wallet, $resourceType, $billable))->count();

            if ($unbilledCount >= $charge->quantity) {
                $this->settleWalletCharge->execute($charge, ChargeOutcome::Succeeded);

                return;
            }

            $this->settleWalletCharge->execute($charge, ChargeOutcome::Partial, $unbilledCount);
        });
    }
}
