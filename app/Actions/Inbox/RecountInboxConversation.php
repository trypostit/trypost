<?php

declare(strict_types=1);

namespace App\Actions\Inbox;

use App\Models\InboxConversation;
use App\Support\Inbox\DirectMessageReplyWindow;
use Illuminate\Support\Facades\DB;

class RecountInboxConversation
{
    public static function execute(InboxConversation $conversation): void
    {
        DB::transaction(function () use ($conversation): void {
            InboxConversation::query()->whereKey($conversation->id)->lockForUpdate()->first();

            $messages = $conversation->messages()->getQuery();
            $inbound = (clone $messages)->inbound();
            $lastInbound = (clone $inbound)->max('platform_created_at');
            $conversation->last_inbound_at = $lastInbound;

            $conversation->forceFill([
                'open_count' => (clone $messages)->open()->count(),
                'message_count' => (clone $messages)->notRemoved()->count(),
                'inbound_count' => (clone $inbound)->notRemoved()->count(),
                'last_message_at' => (clone $messages)->max('platform_created_at'),
                'last_inbound_at' => $lastInbound,
                'reply_window_ends_at' => DirectMessageReplyWindow::forConversation($conversation)->endsAt(),
            ])->save();
        });
    }
}
