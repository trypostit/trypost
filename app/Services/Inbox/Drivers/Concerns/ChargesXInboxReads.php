<?php

declare(strict_types=1);

namespace App\Services\Inbox\Drivers\Concerns;

use App\Actions\Wallet\ChargeWallet;
use App\Actions\Wallet\SettleWalletCharge;
use App\Enums\Wallet\ChargeOutcome;
use App\Enums\Wallet\Operation;
use App\Exceptions\Inbox\XInboxReadSkipped;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Models\SocialAccount;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\Wallet\WalletLock;
use App\Support\Wallet\XBilledResources;
use Closure;
use Illuminate\Http\Client\Response;
use Throwable;

trait ChargesXInboxReads
{
    /**
     * Holds the most the read may cost, sends it and settles it on the
     * resources X returned that this wallet has not paid for today (X bills a
     * resource once per UTC day); a read that throws is refunded in full.
     *
     * @param  Closure(): Response  $read
     * @param  Closure(Response): list<string>  $resourceIds
     *
     * @throws XInboxReadSkipped
     */
    protected function chargedInboxRead(
        SocialAccount $account,
        Operation $operation,
        string $resourceType,
        int $quantity,
        Closure $read,
        Closure $resourceIds,
    ): Response {
        $charge = $this->chargeInboxRead($account, $operation, $quantity);

        try {
            $response = $read();
        } catch (Throwable $exception) {
            $this->refundInboxRead($charge);

            throw $exception;
        }

        $this->settleInboxRead($charge, $resourceType, $resourceIds($response));

        return $response;
    }

    /**
     * @throws XInboxReadSkipped
     */
    private function chargeInboxRead(SocialAccount $account, Operation $operation, int $quantity): ?WalletTransaction
    {
        if (! $account->isInboxEnabled()) {
            throw new XInboxReadSkipped('The X inbox is off for this channel.');
        }

        try {
            return app(ChargeWallet::class)->execute(
                $account->workspace->account,
                $operation,
                $quantity,
                $account,
                $account->workspace,
            );
        } catch (InsufficientBalanceException) {
            throw new XInboxReadSkipped('The wallet cannot cover this X inbox read.');
        }
    }

    /**
     * The claim and the settlement share one wallet lock, so ids are never
     * left claimed for a read that was refunded.
     *
     * @param  list<string>  $resourceIds
     */
    private function settleInboxRead(?WalletTransaction $charge, string $resourceType, array $resourceIds): void
    {
        if (blank($charge)) {
            return;
        }

        WalletLock::run($charge->wallet_id, function (Wallet $wallet) use ($charge, $resourceType, $resourceIds): void {
            $billable = collect($resourceIds)->unique()->take($charge->quantity)->values()->all();
            $unbilledCount = count(XBilledResources::claimUnbilled($wallet, $resourceType, $billable));

            if ($unbilledCount >= $charge->quantity) {
                app(SettleWalletCharge::class)->execute($charge, ChargeOutcome::Succeeded);

                return;
            }

            app(SettleWalletCharge::class)->execute($charge, ChargeOutcome::Partial, $unbilledCount);
        });
    }

    private function refundInboxRead(?WalletTransaction $charge): void
    {
        if (blank($charge)) {
            return;
        }

        rescue(fn (): bool => app(SettleWalletCharge::class)->execute($charge, ChargeOutcome::Failed));
    }
}
