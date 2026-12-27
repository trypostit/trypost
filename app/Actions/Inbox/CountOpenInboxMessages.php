<?php

declare(strict_types=1);

namespace App\Actions\Inbox;

use App\Dto\Inbox\ChannelSelection;
use App\Enums\Inbox\InboxDateRange;
use App\Enums\Inbox\InboxTab;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;

class CountOpenInboxMessages
{
    /**
     * Everything open in every tab and channel, read from the conversations'
     * cached counts.
     *
     * @return array{total: int, channels: array<string, int>}
     */
    public static function forSidebar(Workspace $workspace): array
    {
        return self::totals(InboxConversation::query()
            ->where(fn (Builder $visible) => collect(InboxTab::cases())->each(
                fn (InboxTab $tab) => $visible->orWhere(fn (Builder $inTab) => $inTab->visibleInTab($workspace, $tab)),
            ))
            ->where('open_count', '>', 0)
            ->groupBy('social_account_id')
            ->selectRaw('social_account_id, SUM(open_count) as open_total'));
    }

    /**
     * The open messages of one tab written in the range, as the inbox page
     * lists them.
     *
     * @return array{total: int, channels: array<string, int>}
     */
    public static function inTab(Workspace $workspace, InboxTab $tab, InboxDateRange $range, ChannelSelection $channels): array
    {
        return self::totals(InboxMessage::query()
            ->open()
            ->where('platform_created_at', '>=', $range->since())
            ->whereHas('conversation', fn (Builder $conversations) => $channels->constrain($conversations->visibleInTab($workspace, $tab)))
            ->groupBy('social_account_id')
            ->selectRaw('social_account_id, COUNT(*) as open_total'));
    }

    /**
     * @param  Builder<InboxMessage>|Builder<InboxConversation>  $query
     * @return array{total: int, channels: array<string, int>}
     */
    private static function totals(Builder $query): array
    {
        $channels = $query->toBase()
            ->pluck('open_total', 'social_account_id')
            ->map(fn (mixed $total): int => (int) $total)
            ->all();

        return [
            'total' => collect($channels)->sum(),
            'channels' => $channels,
        ];
    }
}
