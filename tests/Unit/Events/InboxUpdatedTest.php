<?php

declare(strict_types=1);

use App\Enums\Inbox\ConversationKind;
use App\Events\InboxUpdated;
use App\Models\InboxConversation;
use App\Models\Post;
use Illuminate\Broadcasting\PrivateChannel;

test('the event broadcasts on the workspace channel, on the broadcasts queue', function () {
    $event = new InboxUpdated('workspace-1', null);

    expect($event->broadcastOn())->toEqual([new PrivateChannel('workspace.workspace-1')])
        ->and($event->broadcastAs())->toBe('inbox.updated')
        ->and($event->broadcastQueue())->toBe('broadcasts');
});

test('the event carries the conversation kind, channel and post', function () {
    $conversation = InboxConversation::factory()->create(['kind' => ConversationKind::Comment]);
    $post = Post::factory()->forAccount($conversation->socialAccount)->published()->create();
    $conversation->update(['post_id' => $post->id]);

    expect((new InboxUpdated($conversation->workspace_id, $conversation->id))->broadcastWith())->toBe([
        'conversation_id' => $conversation->id,
        'kind' => 'comment',
        'channel_id' => $conversation->social_account_id,
        'post_id' => $post->id,
    ]);
});

test('the event without a conversation, or with one that is gone, carries no kind, channel or post', function (?string $conversationId) {
    expect((new InboxUpdated('workspace-1', $conversationId))->broadcastWith())->toBe([
        'conversation_id' => $conversationId,
        'kind' => null,
        'channel_id' => null,
        'post_id' => null,
    ]);
})->with([
    'a bulk change' => [null],
    'a deleted conversation' => ['019b0000-0000-7000-8000-000000000000'],
]);
