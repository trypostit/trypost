<?php

declare(strict_types=1);

namespace App\Actions\Inbox;

use App\Enums\Inbox\DeliveryStatus;
use App\Enums\Inbox\MessageDirection;
use App\Enums\Post\Origin;
use App\Jobs\Inbox\SendOutboundInboxMessage;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class QueueOutboundInboxMessage
{
    public static function execute(InboxConversation $conversation, User $user, string $text, ?InboxMessage $parent = null): InboxMessage
    {
        $account = $conversation->socialAccount;

        $message = DB::transaction(fn (): InboxMessage => InboxMessage::query()->create([
            'inbox_conversation_id' => $conversation->id,
            'social_account_id' => $account->id,
            'parent_id' => $parent?->id,
            'root_id' => $parent?->threadRootId(),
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

        SendOutboundInboxMessage::dispatch($message->id)->afterCommit();

        return $message;
    }
}
