<?php

declare(strict_types=1);

namespace App\Actions\Inbox;

use App\Enums\Inbox\MessageDirection;
use App\Models\InboxMessage;
use App\Models\User;
use App\Services\Inbox\InboxDrivers;
use App\Support\Inbox\InboxSendLimit;
use App\Support\Wallet\XPublishCost;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ReplyToInboxMessage
{
    public static function execute(InboxMessage $parent, User $user, string $text): InboxMessage
    {
        if ($parent->conversation?->isDirectMessage()) {
            throw ValidationException::withMessages(['message' => __('inbox.errors.reply_in_conversation')]);
        }

        $text = Str::trim($text);
        $account = $parent->socialAccount;
        $driver = app(InboxDrivers::class)->forPlatform($account->platform);

        if (blank($driver) || $parent->direction !== MessageDirection::Inbound || filled($parent->removed_at) || blank($parent->platform_message_id)) {
            throw ValidationException::withMessages(['message' => __('inbox.errors.not_replyable')]);
        }

        if (! $parent->acceptsReplies()) {
            throw ValidationException::withMessages(['message' => __('inbox.errors.tag_reply_unsupported')]);
        }

        AssertInboxChannelConnected::execute($account, $user, 'text');

        if (blank($text)) {
            throw ValidationException::withMessages(['text' => __('inbox.errors.empty_reply')]);
        }

        $limit = $driver->replyLimit($account);

        if (! $limit->fits($text)) {
            throw ValidationException::withMessages(['text' => $limit->replyTooLongMessage()]);
        }

        AssertXInboxWrite::execute($account, XPublishCost::segmentOperation($text), 'text');

        InboxSendLimit::hit($account, 'text');

        return QueueOutboundInboxMessage::reply($parent, $user, $text);
    }
}
