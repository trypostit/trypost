<?php

declare(strict_types=1);

namespace App\Actions\Inbox;

use App\Enums\Inbox\DeliveryError;
use App\Enums\Inbox\DeliveryStatus;
use App\Enums\Inbox\OutboundMessageKind;
use App\Enums\Wallet\Operation;
use App\Jobs\Inbox\SendOutboundInboxMessage;
use App\Models\InboxMessage;
use App\Models\User;
use App\Support\Inbox\InboxSendLimit;
use App\Support\Wallet\XPublishCost;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RetryOutboundInboxMessage
{
    public static function execute(InboxMessage $failed, User $user): InboxMessage
    {
        $retried = DB::transaction(function () use ($failed, $user): InboxMessage {
            $message = InboxMessage::query()->lockForUpdate()->findOrFail($failed->id);

            if (! $message->canRetry()) {
                throw ValidationException::withMessages(['message' => self::refusal($message)]);
            }

            AssertInboxChannelConnected::execute($message->socialAccount, $user, 'message');

            AssertXInboxWrite::execute($message->socialAccount, self::xOperation($message), 'message');

            if ($message->conversation->isDirectMessage()) {
                SendInboxDirectMessage::assertWindowOpen($message->conversation);
            }

            InboxSendLimit::hit($message->socialAccount, 'message');

            $message->forceFill([
                'delivery_status' => DeliveryStatus::Sending,
                'delivery_error' => null,
                'delivery_attempted_at' => null,
            ])->save();

            return $message;
        });

        SendOutboundInboxMessage::dispatch($retried->id, $retried->conversation->outboundKind())->afterCommit();

        return $retried;
    }

    private static function xOperation(InboxMessage $message): Operation
    {
        return match ($message->conversation->outboundKind()) {
            OutboundMessageKind::Reply => XPublishCost::segmentOperation($message->body),
            OutboundMessageKind::DirectMessage => Operation::XDirectMessageCreate,
        };
    }

    private static function refusal(InboxMessage $message): string
    {
        if ($message->delivery_error === DeliveryError::Unconfirmed) {
            return __('inbox.errors.unconfirmed_retry', ['network' => $message->socialAccount->platform->label()]);
        }

        return __('inbox.errors.not_retryable');
    }
}
