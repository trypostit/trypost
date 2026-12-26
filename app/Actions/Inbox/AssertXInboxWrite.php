<?php

declare(strict_types=1);

namespace App\Actions\Inbox;

use App\Actions\Wallet\ChargeWallet;
use App\Enums\Wallet\Operation;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Models\InboxConversation;
use App\Models\SocialAccount;
use App\Support\Wallet\XPublishCost;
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
    public static function execute(SocialAccount $account, ?InboxConversation $conversation, string $text, string $field = 'text'): void
    {
        $operation = self::operationFor($conversation, $text);

        if (! $account->billsXReads()) {
            return;
        }

        if (! $account->isInboxEnabled()) {
            throw ValidationException::withMessages([$field => __('inbox.errors.inbox_off')]);
        }

        try {
            app(ChargeWallet::class)->assertCovers($account->workspace->account, $operation->priceMicros(), $operation);
        } catch (InsufficientBalanceException) {
            throw ValidationException::withMessages([$field => __('inbox.errors.insufficient_balance')]);
        }
    }

    public static function operationFor(?InboxConversation $conversation, string $text): Operation
    {
        if ($conversation?->isFlat()) {
            return Operation::XDmCreate;
        }

        return XPublishCost::segmentOperation($text);
    }
}
