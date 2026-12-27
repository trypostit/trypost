<?php

declare(strict_types=1);

namespace App\Actions\Inbox;

use App\Dto\Inbox\ChannelSelection;
use App\Enums\Inbox\InboxTab;
use App\Enums\Inbox\MessageDirection;
use App\Enums\SocialAccount\Platform;
use App\Events\InboxUpdated;
use App\Events\InboxWorkspaceUpdated;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ResolveInboxMessages
{
    private const int UPDATE_CHUNK = 1000;

    public static function message(User $user, InboxMessage $message): int
    {
        $conversation = $message->conversation;

        return self::resolveConversation($conversation, $user, self::unresolvedInbound($conversation->workspace_id)->whereKey($message->id));
    }

    public static function thread(User $user, InboxMessage $message): int
    {
        $conversation = $message->conversation;
        $rootId = $message->threadRootId();

        return self::resolveConversation($conversation, $user, self::unresolvedInbound($conversation->workspace_id)
            ->where(fn (Builder $thread) => $thread->where('id', $rootId)->orWhere('root_id', $rootId)));
    }

    public static function conversation(User $user, InboxConversation $conversation): int
    {
        return self::resolveConversation($conversation, $user, self::unresolvedInbound($conversation->workspace_id)->where('inbox_conversation_id', $conversation->id));
    }

    public static function all(Workspace $workspace, User $user, InboxTab $tab, ChannelSelection $channels): int
    {
        return self::resolveTab($workspace, $user, self::inTab($workspace, $tab, $channels));
    }

    public static function older(Workspace $workspace, User $user, InboxTab $tab, ChannelSelection $channels): int
    {
        return self::resolveTab($workspace, $user, self::inTab($workspace, $tab, $channels)->where('platform_created_at', '<', now()->subMonth()));
    }

    /**
     * @return Builder<InboxMessage>
     */
    private static function unresolvedInbound(string $workspaceId): Builder
    {
        return InboxMessage::query()
            ->where('direction', MessageDirection::Inbound->value)
            ->whereNull('resolved_at')
            ->whereNull('removed_at')
            ->whereHas('conversation', fn (Builder $conversations) => $conversations->where('workspace_id', $workspaceId))
            ->whereHas('socialAccount', fn (Builder $accounts) => $accounts->whereIn('platform', Platform::inboxNetworkValues()));
    }

    /**
     * @return Builder<InboxMessage>
     */
    private static function inTab(Workspace $workspace, InboxTab $tab, ChannelSelection $channels): Builder
    {
        return $channels->constrain(self::unresolvedInbound($workspace->id)
            ->open()
            ->whereHas('conversation', fn (Builder $conversations) => $conversations->visibleInTab($workspace, $tab)));
    }

    /**
     * @param  Builder<InboxMessage>  $query
     */
    private static function resolveConversation(InboxConversation $conversation, User $user, Builder $query): int
    {
        $resolved = self::resolve($query, $user);

        if ($resolved > 0) {
            InboxUpdated::dispatch($conversation);
        }

        return $resolved;
    }

    /**
     * @param  Builder<InboxMessage>  $query
     */
    private static function resolveTab(Workspace $workspace, User $user, Builder $query): int
    {
        $resolved = self::resolve($query, $user);

        if ($resolved > 0) {
            InboxWorkspaceUpdated::dispatch($workspace->id);
        }

        return $resolved;
    }

    /**
     * @param  Builder<InboxMessage>  $query
     */
    private static function resolve(Builder $query, User $user): int
    {
        return DB::transaction(function () use ($query, $user): int {
            $messages = $query->get(['id', 'inbox_conversation_id']);
            $conversationIds = $messages->pluck('inbox_conversation_id')->unique()->values();

            if ($messages->isEmpty()) {
                return 0;
            }

            $resolved = $messages->pluck('id')->chunk(self::UPDATE_CHUNK)->sum(fn (Collection $ids): int => InboxMessage::query()
                ->whereKey($ids->all())
                ->whereNull('resolved_at')
                ->update(['resolved_at' => now(), 'resolved_by_user_id' => $user->id]));

            InboxConversation::query()->whereIn('id', $conversationIds)->orderBy('id')->get()
                ->each(fn (InboxConversation $touched) => RecountInboxConversation::execute($touched));

            return $resolved;
        });
    }
}
