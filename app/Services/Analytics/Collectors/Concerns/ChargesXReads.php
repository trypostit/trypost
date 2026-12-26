<?php

declare(strict_types=1);

namespace App\Services\Analytics\Collectors\Concerns;

use App\Actions\Wallet\ChargeXRead;
use App\Dto\Wallet\XReadSettlement;
use App\Enums\Wallet\Operation;
use App\Enums\Wallet\XBilledResourceType;
use App\Exceptions\Analytics\AnalyticsCollectionException;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Models\SocialAccount;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\Response;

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
        return $this->sendChargedRead($account, $operation, $quantity, $chargeable, $read, XReadSettlement::onReturnedQuantity($returnedQuantity));
    }

    /**
     * A post read settles on the posts X returned that this wallet has not
     * paid for that UTC day, so a post the inbox already read costs nothing here.
     *
     * @param  Closure(): Response  $read
     *
     * @throws AnalyticsCollectionException
     */
    protected function chargedPostRead(SocialAccount $account, Closure $read, int $quantity = 1, ?Model $chargeable = null): Response
    {
        return $this->sendChargedRead($account, Operation::XPostRead, $quantity, $chargeable, $read, XReadSettlement::onResources(XBilledResourceType::Post));
    }

    protected function returnedOneResource(Response $response): int
    {
        if (filled($response->json('data'))) {
            return 1;
        }

        return 0;
    }

    /**
     * @param  Closure(): Response  $read
     *
     * @throws AnalyticsCollectionException
     */
    private function sendChargedRead(SocialAccount $account, Operation $operation, int $quantity, ?Model $chargeable, Closure $read, XReadSettlement $settlement): Response
    {
        if (! $account->isAnalyticsEnabled()) {
            throw AnalyticsCollectionException::skipped('X analytics is off for this channel.');
        }

        try {
            return app(ChargeXRead::class)->send($account, $operation, $quantity, $chargeable ?? $account, $read, $settlement);
        } catch (InsufficientBalanceException) {
            throw AnalyticsCollectionException::skipped('The wallet cannot cover this X read.');
        }
    }
}
