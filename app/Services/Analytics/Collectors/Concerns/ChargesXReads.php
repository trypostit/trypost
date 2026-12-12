<?php

declare(strict_types=1);

namespace App\Services\Analytics\Collectors\Concerns;

use App\Actions\Wallet\ChargeWallet;
use App\Enums\Wallet\ChargeOutcome;
use App\Enums\Wallet\Operation;
use App\Exceptions\Analytics\AnalyticsCollectionException;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Jobs\Wallet\SettleWalletCharge;
use App\Models\SocialAccount;
use App\Models\WalletTransaction;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\Response;
use Throwable;

trait ChargesXReads
{
    /**
     * @param  array<string, mixed>  $meta
     *
     * @throws AnalyticsCollectionException
     */
    protected function chargeRead(SocialAccount $account, Operation $operation, int $quantity, ?Model $chargeable = null, array $meta = []): ?WalletTransaction
    {
        if (! $account->isAnalyticsEnabled()) {
            throw AnalyticsCollectionException::skipped('X analytics is off for this channel.');
        }

        $chargeable ??= $account;

        try {
            return app(ChargeWallet::class)->execute(
                $account->workspace->account,
                $operation,
                $quantity,
                $chargeable,
                $account->workspace,
                [...$meta, 'requested' => $quantity],
            );
        } catch (InsufficientBalanceException) {
            throw AnalyticsCollectionException::skipped('The wallet cannot cover this X read.');
        }
    }

    /**
     * Sends the charged read; a read that fails in any way, before or after
     * reaching X, is refunded in full and rethrown.
     *
     * @param  Closure(): Response  $read
     */
    protected function sendChargedRead(?WalletTransaction $charge, Closure $read): Response
    {
        try {
            return $read();
        } catch (Throwable $exception) {
            $this->refundRead($charge);

            throw $exception;
        }
    }

    protected function settleRead(?WalletTransaction $charge, int $returnedQuantity): void
    {
        if (blank($charge)) {
            return;
        }

        if ($returnedQuantity >= $charge->quantity) {
            SettleWalletCharge::dispatch($charge, ChargeOutcome::Succeeded);

            return;
        }

        SettleWalletCharge::dispatch($charge, ChargeOutcome::Partial, $returnedQuantity);
    }

    protected function refundRead(?WalletTransaction $charge): void
    {
        if (blank($charge)) {
            return;
        }

        SettleWalletCharge::dispatch($charge, ChargeOutcome::Failed);
    }
}
