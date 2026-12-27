<?php

declare(strict_types=1);

namespace App\Services\Inbox\Drivers\Concerns;

use App\Actions\Wallet\ChargeXRead;
use App\Dto\Wallet\XReadSettlement;
use App\Enums\Wallet\Operation;
use App\Enums\Wallet\XBilledResourceType;
use App\Exceptions\Inbox\XInboxReadSkippedException;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Models\SocialAccount;
use Closure;
use Illuminate\Http\Client\Response;

trait ChargesXInboxReads
{
    /**
     * @param  Closure(): Response  $read
     *
     * @throws XInboxReadSkippedException
     */
    protected function chargedInboxRead(SocialAccount $account, Operation $operation, XBilledResourceType $type, int $quantity, Closure $read): Response
    {
        if (! $account->isXInboxStillEnabled()) {
            throw XInboxReadSkippedException::inboxDisabled();
        }

        try {
            return app(ChargeXRead::class)->send($account, $operation, $quantity, $account, $read, XReadSettlement::onResources($type));
        } catch (InsufficientBalanceException) {
            throw XInboxReadSkippedException::insufficientBalance();
        }
    }
}
