<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Many conversations of the workspace changed at once (resolving a whole
 * tab): the open inbox reloads instead of one conversation.
 */
class InboxWorkspaceUpdated implements ChangesInbox, ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets;

    public function __construct(public readonly string $workspaceId) {}

    public function broadcastAs(): string
    {
        return 'inbox.updated';
    }

    public function broadcastOn(): array
    {
        return [new PrivateChannel("workspace.{$this->workspaceId}")];
    }

    /**
     * Same event name and shape as InboxUpdated, naming no conversation.
     *
     * @return array{conversation_id: null, kind: null, channel_id: null, post_id: null}
     */
    public function broadcastWith(): array
    {
        return [
            'conversation_id' => null,
            'kind' => null,
            'channel_id' => null,
            'post_id' => null,
        ];
    }

    public function broadcastQueue(): string
    {
        return 'broadcasts';
    }
}
