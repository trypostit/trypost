<?php

declare(strict_types=1);

namespace App\Actions\Inbox;

use App\Enums\Inbox\DeliveryStatus;
use App\Enums\Inbox\MessageDirection;
use App\Enums\Inbox\OutboundMessageKind;
use App\Enums\Post\Origin;
use App\Jobs\Inbox\SendOutboundInboxMessage;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class QueueOutboundInboxMessage
{
    public static function reply(InboxMessage $parent, User $user, string $text): InboxMessage
    {
        return self::queue($parent->conversation, $user, $text, OutboundMessageKind::Reply, [
            'parent_id' => $parent->id,
            'root_id' => $parent->threadRootId(),
        ]);
    }

    public static function directMessage(InboxConversation $conversation, User $user, string $text): InboxMessage
    {
        return self::queue($conversation, $user, $text, OutboundMessageKind::DirectMessage, []);
    }

    /**
     * @param  array{parent_id?: string, root_id?: string}  $thread
     */
    private static function queue(InboxConversation $conversation, User $user, string $text, OutboundMessageKind $kind, array $thread): InboxMessage
    {
        $account = $conversation->socialAccount;

        $message = DB::transaction(fn (): InboxMessage => InboxMessage::query()->create([
            ...$thread,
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

        SendOutboundInboxMessage::dispatch($message->id, $kind)->afterCommit();

        return $message;
    }
}
