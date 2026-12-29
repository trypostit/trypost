<?php

declare(strict_types=1);

namespace App\Actions\Inbox;

use App\Models\InboxMessage;
use Illuminate\Database\Eloquent\Builder;

class MarkInboxThreadAnswered
{
    public static function execute(InboxMessage $outbound): void
    {
        $isDirectMessage = (bool) $outbound->loadMissing('conversation')->conversation?->isDirectMessage();
        $rootId = $outbound->root_id ?? $outbound->parent_id;

        if ((! $isDirectMessage && blank($rootId)) || filled($outbound->removed_at)) {
            return;
        }

        InboxMessage::query()
            ->where('inbox_conversation_id', $outbound->inbox_conversation_id)
            ->inbound()
            ->whereNull('answered_at')
            ->when(! $isDirectMessage, fn (Builder $query) => $query->inThread($rootId))
            ->where('platform_created_at', '<=', $outbound->platform_created_at)
            ->update(['answered_at' => $outbound->platform_created_at]);
    }
}
