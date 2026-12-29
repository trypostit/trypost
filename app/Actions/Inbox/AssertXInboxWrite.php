<?php

declare(strict_types=1);

namespace App\Actions\Inbox;

use App\Actions\Wallet\ChargeWallet;
use App\Enums\Wallet\Operation;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Models\SocialAccount;
use Illuminate\Validation\ValidationException;

class AssertXInboxWrite
{
    /**
     * Refuses an X reply or direct message before it is queued when the owner
     * turned the channel's Inbox off or the wallet cannot pay for it; the
     * driver checks both again when it sends.
     *
     * @throws ValidationException
     */
    public static function execute(SocialAccount $account, Operation $operation, string $field): void
    {
        if (! $account->billsXReads()) {
            return;
        }

        if (! $account->isInboxEnabled()) {
            throw ValidationException::withMessages([$field => __('inbox.errors.inbox_off')]);
        }

        try {
            app(ChargeWallet::class)->assertCoversOne($account->workspace->account, $operation);
        } catch (InsufficientBalanceException) {
            throw ValidationException::withMessages([$field => __('inbox.errors.insufficient_balance')]);
        }
    }
}
