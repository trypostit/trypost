<?php

declare(strict_types=1);

namespace App\Services\Analytics\Collectors\Concerns;

use App\Actions\Wallet\ChargeXRead;
use App\Enums\Wallet\ChargeOutcome;
use App\Enums\Wallet\Operation;
use App\Exceptions\Analytics\AnalyticsCollectionException;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Jobs\Wallet\SettleWalletCharge;
use App\Models\SocialAccount;
use App\Models\WalletTransaction;
use App\Support\Wallet\XBilledResources;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Arr;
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
        Closure $read,
        Closure $returnedQuantity,
        int $quantity = 1,
        ?Model $chargeable = null,
    ): Response {
        $charge = $this->chargeRead($account, $operation, $quantity, $chargeable);

        try {
            $response = $read();
        } catch (Throwable $exception) {
            $this->refundRead($charge);

            throw $exception;
        }

        $this->settleRead($charge, $returnedQuantity($response));

        return $response;
    }

    /**
     * A post read settles on the posts X returned that this wallet has not
     * paid for today, so a post the inbox already read costs nothing here.
     *
     * @param  Closure(): Response  $read
     *
     * @throws AnalyticsCollectionException
     */
    protected function chargedPostRead(SocialAccount $account, Closure $read, int $quantity = 1, ?Model $chargeable = null): Response
    {
        $charge = $this->chargeRead($account, Operation::XPostRead, $quantity, $chargeable);

        try {
            $response = $read();
        } catch (Throwable $exception) {
            $this->refundRead($charge);

            throw $exception;
        }

        app(ChargeXRead::class)->settleOnResources($charge, XBilledResources::POST, $this->returnedPostIds($response));

        return $response;
    }

    /**
     * A lookup by id answers one post in `data`; a list answers several.
     *
     * @return list<string>
     */
    private function returnedPostIds(Response $response): array
    {
        $posts = (array) $response->json('data', []);

        if (! Arr::isList($posts)) {
            $posts = [$posts];
        }

        return collect($posts)
            ->pluck('id')
            ->filter()
            ->map(fn (mixed $id): string => (string) $id)
            ->values()
            ->all();
    }

    protected function returnedOneResource(Response $response): int
    {
        if (filled($response->json('data'))) {
            return 1;
        }

        return 0;
    }

    /**
     * @throws AnalyticsCollectionException
     */
    private function chargeRead(SocialAccount $account, Operation $operation, int $quantity, ?Model $chargeable): ?WalletTransaction
    {
        if (! $account->isAnalyticsEnabled()) {
            throw AnalyticsCollectionException::skipped('X analytics is off for this channel.');
        }

        try {
            return app(ChargeXRead::class)->hold($account, $operation, $quantity, $chargeable ?? $account);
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
