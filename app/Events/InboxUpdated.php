<?php

declare(strict_types=1);

namespace App\Events;

use App\Enums\Inbox\ConversationKind;
use App\Models\InboxConversation;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Collection;

/**
 * Captures the conversation when it is dispatched, so the broadcast reads no
 * row and still names a conversation deleted before it runs.
 */
class InboxUpdated implements ChangesInbox, ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets;

    public readonly string $workspaceId;

    public readonly string $conversationId;

    public readonly ConversationKind $kind;

    public readonly string $channelId;

    public readonly ?string $postId;

    public function __construct(InboxConversation $conversation)
    {
        $this->workspaceId = $conversation->workspace_id;
        $this->conversationId = $conversation->id;
        $this->kind = $conversation->kind;
        $this->channelId = $conversation->social_account_id;
        $this->postId = $conversation->post_id;
    }

    /**
     * @param  Collection<int, string>  $conversationIds
     */
    public static function dispatchForConversations(Collection $conversationIds): void
    {
        if ($conversationIds->isEmpty()) {
            return;
        }

        InboxConversation::query()
            ->whereKey($conversationIds->unique()->values())
            ->get(['id', 'workspace_id', 'kind', 'social_account_id', 'post_id'])
            ->each(fn (InboxConversation $conversation) => self::dispatch($conversation));
    }

    public function broadcastAs(): string
    {
        return 'inbox.updated';
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel("workspace.{$this->workspaceId}")];
    }

    /**
     * The conversation's kind and channel let the open inbox tell whether the
     * change belongs to the tab and channels on screen; its post lets a post
     * opened before its first comment pick up the conversation that comment
     * started.
     *
     * @return array{conversation_id: string, kind: string, channel_id: string, post_id: string|null}
     */
    public function broadcastWith(): array
    {
        return [
            'conversation_id' => $this->conversationId,
            'kind' => $this->kind->value,
            'channel_id' => $this->channelId,
            'post_id' => $this->postId,
        ];
    }

    public function broadcastQueue(): string
    {
        return 'broadcasts';
    }
}
