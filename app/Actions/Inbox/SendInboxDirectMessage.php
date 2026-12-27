<?php

declare(strict_types=1);

namespace App\Actions\Inbox;

use App\Dto\Inbox\MessageLimit;
use App\Enums\Inbox\DeliveryStatus;
use App\Enums\Inbox\MessageDirection;
use App\Enums\Inbox\ReplyLengthUnit;
use App\Enums\Post\Origin;
use App\Exceptions\Inbox\ReplyWindowClosedException;
use App\Jobs\Inbox\SendInboxReply;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SendInboxDirectMessage
{
    private const int DEFAULT_WINDOW_HOURS = 24;

    public static function execute(InboxConversation $conversation, User $user, string $text): InboxMessage
    {
        $text = Str::trim($text);
        $account = $conversation->socialAccount;
        $driver = $conversation->directMessageDriver();

        if (! $driver) {
            throw ValidationException::withMessages(['conversation' => __('inbox.errors.not_direct_message')]);
        }

        self::assertWindowOpen($conversation);

        if (blank($text)) {
            throw ValidationException::withMessages(['text' => __('inbox.errors.empty_message')]);
        }

        $limit = $driver->directMessageLimit($account);

        if (! $limit->fits($driver->directMessageText($conversation, $text))) {
            throw ValidationException::withMessages(['text' => self::tooLongMessage($limit, $account)]);
        }

        AssertXInboxWrite::execute($account, $conversation, $text);

        $message = DB::transaction(fn (): InboxMessage => InboxMessage::query()->create([
            'inbox_conversation_id' => $conversation->id,
            'social_account_id' => $account->id,
            'direction' => MessageDirection::Outbound,
            'sent_by_user_id' => $user->id,
            'origin' => Origin::TryPost,
            'delivery_status' => DeliveryStatus::Sending,
            'author_platform_id' => $account->platform_user_id,
            'author_name' => $account->display_name,
            'author_username' => $account->username,
            'body' => $text,
            'platform_created_at' => now(),
        ]));

        SendInboxReply::dispatch($message->id)->afterCommit();

        return $message;
    }

    /**
     * Refuses a message once the network's time to answer the person's last
     * message has run out (Instagram and Messenger: 24 hours), or before the
     * person ever wrote, read live.
     *
     * @throws ReplyWindowClosedException
     */
    public static function assertWindowOpen(InboxConversation $conversation): void
    {
        if ($conversation->isReplyWindowOpen()) {
            return;
        }

        throw ReplyWindowClosedException::withMessages(['text' => __('inbox.errors.window_closed', [
            'network' => $conversation->socialAccount?->platform->label(),
            'person' => self::person($conversation),
            'window' => trans_choice('inbox.errors.window_hours', self::windowHours($conversation)),
        ])]);
    }

    private static function tooLongMessage(MessageLimit $limit, SocialAccount $account): string
    {
        if ($limit->unit === ReplyLengthUnit::Bytes) {
            return __('inbox.errors.message_too_long_for_network', ['network' => $account->platform->label()]);
        }

        return __('inbox.errors.message_too_long', ['max' => $limit->max]);
    }

    private static function windowHours(InboxConversation $conversation): int
    {
        $endsAt = $conversation->liveReplyWindowEndsAt();

        if (blank($endsAt) || blank($conversation->last_inbound_at)) {
            return self::DEFAULT_WINDOW_HOURS;
        }

        return (int) round($conversation->last_inbound_at->diffInHours($endsAt));
    }

    private static function person(InboxConversation $conversation): ?string
    {
        if (filled($conversation->participant_username)) {
            return "@{$conversation->participant_username}";
        }

        return $conversation->participant_name;
    }
}
