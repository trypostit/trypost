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
     * Charges the read, sends it and settles it on what X returned; a read
     * that fails in any way, before or after reaching X, is refunded in full
     * and rethrown.
     *
     * @param  Closure(): Response  $read
     * @param  Closure(Response): int  $returnedQuantity
     *
     * @throws AnalyticsCollectionException
     */
    protected function chargedRead(
        SocialAccount $account,
        Operation $operation,
        string $endpoint,
        Closure $read,
        Closure $returnedQuantity,
        int $quantity = 1,
        ?Model $chargeable = null,
    ): Response {
        $charge = $this->chargeRead($account, $operation, $quantity, $chargeable, ['endpoint' => $endpoint]);

        try {
            $response = $read();
        } catch (Throwable $exception) {
            $this->refundRead($charge);

            throw $exception;
        }

        $this->settleRead($charge, $returnedQuantity($response));

        return $response;
    }

    protected function returnedOneResource(Response $response): int
    {
        if (filled($response->json('data'))) {
            return 1;
        }

        return 0;
    }

    /**
     * @param  array<string, mixed>  $meta
     *
     * @throws AnalyticsCollectionException
     */
    private function chargeRead(SocialAccount $account, Operation $operation, int $quantity, ?Model $chargeable, array $meta): ?WalletTransaction
    {
        if (! $account->isAnalyticsEnabled()) {
            throw AnalyticsCollectionException::skipped('X analytics is off for this channel.');
        }

        try {
            return app(ChargeWallet::class)->execute(
                $account->workspace->account,
                $operation,
                $quantity,
                $chargeable ?? $account,
                $account->workspace,
                $meta,
            );
        } catch (InsufficientBalanceException) {
            throw AnalyticsCollectionException::skipped('The wallet cannot cover this X read.');
        }
    }

    private function settleRead(?WalletTransaction $charge, int $returnedQuantity): void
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

    private function refundRead(?WalletTransaction $charge): void
    {
        if (blank($charge)) {
            return;
        }

        SettleWalletCharge::dispatch($charge, ChargeOutcome::Failed);
    }
}
