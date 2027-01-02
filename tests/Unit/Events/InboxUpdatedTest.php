<?php

declare(strict_types=1);

use App\Enums\Inbox\ConversationKind;
use App\Events\InboxUpdated;
use App\Events\InboxWorkspaceUpdated;
use App\Models\InboxConversation;
use App\Models\Post;
use Illuminate\Broadcasting\PrivateChannel;

test('the event broadcasts on the workspace channel, on the broadcasts queue', function (): void {
    $conversation = InboxConversation::factory()->create();
    $event = new InboxUpdated($conversation);

    expect($event->broadcastOn())->toEqual([new PrivateChannel("workspace.{$conversation->workspace_id}")])
        ->and($event->broadcastAs())->toBe('inbox.updated')
        ->and($event->broadcastQueue())->toBe('broadcasts');
});

test('the event carries the conversation kind, channel and post', function (): void {
    $conversation = InboxConversation::factory()->create(['kind' => ConversationKind::Comment]);
    $post = Post::factory()->forAccount($conversation->socialAccount)->published()->create();
    $conversation->update(['post_id' => $post->id]);

    expect((new InboxUpdated($conversation))->broadcastWith())->toBe([
        'conversation_id' => $conversation->id,
        'kind' => 'comment',
        'channel_id' => $conversation->social_account_id,
        'post_id' => $post->id,
    ]);
});

test('the event still names a conversation deleted before it broadcasts', function (): void {
    $conversation = InboxConversation::factory()->create(['kind' => ConversationKind::Mention]);
    $event = new InboxUpdated($conversation);

    $conversation->delete();

    expect($event->broadcastWith())->toBe([
        'conversation_id' => $conversation->id,
        'kind' => 'mention',
        'channel_id' => $conversation->social_account_id,
        'post_id' => null,
    ]);
});

test('the workspace event broadcasts under the same name, naming no conversation', function (): void {
    $event = new InboxWorkspaceUpdated('workspace-1');

    expect($event->broadcastOn())->toEqual([new PrivateChannel('workspace.workspace-1')])
        ->and($event->broadcastAs())->toBe('inbox.updated')
        ->and($event->broadcastQueue())->toBe('broadcasts')
        ->and($event->broadcastWith())->toBe([
            'conversation_id' => null,
            'kind' => null,
            'channel_id' => null,
            'post_id' => null,
        ]);
});
