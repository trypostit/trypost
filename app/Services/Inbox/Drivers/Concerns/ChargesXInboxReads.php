<?php

declare(strict_types=1);

namespace App\Services\Inbox\Drivers\Concerns;

use App\Actions\Wallet\ChargeXRead;
use App\Actions\Wallet\SettleWalletCharge;
use App\Enums\Wallet\ChargeOutcome;
use App\Enums\Wallet\Operation;
use App\Exceptions\Inbox\XInboxReadSkipped;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Models\SocialAccount;
use App\Models\WalletTransaction;
use Closure;
use Illuminate\Http\Client\Response;
use Throwable;

trait ChargesXInboxReads
{
    /**
     * Holds the most the read may cost, sends it and settles it on the
     * resources X returned that this wallet has not paid for today; a read
     * that throws is refunded in full.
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

        app(ChargeXRead::class)->settleOnResources($charge, $resourceType, $resourceIds($response));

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
            return app(ChargeXRead::class)->hold($account, $operation, $quantity, $account);
        } catch (InsufficientBalanceException) {
            throw new XInboxReadSkipped('The wallet cannot cover this X inbox read.');
        }
    }

    private function refundInboxRead(?WalletTransaction $charge): void
    {
        if (blank($charge)) {
            return;
        }

        rescue(fn (): bool => app(SettleWalletCharge::class)->execute($charge, ChargeOutcome::Failed));
    }
}
