<?php

declare(strict_types=1);

use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\MessageDirection;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\Post;
use App\Models\SocialAccount;

test('a conversation has nested messages', function (): void {
    $conversation = InboxConversation::factory()->create();
    $comment = InboxMessage::factory()->for($conversation, 'conversation')->create();
    $reply = InboxMessage::factory()->for($conversation, 'conversation')->outbound()->create([
        'parent_id' => $comment->id,
        'root_id' => $comment->id,
    ]);

    expect($conversation->kind)->toBe(ConversationKind::Comment)
        ->and($conversation->messages)->toHaveCount(2)
        ->and($reply->parent->is($comment))->toBeTrue()
        ->and($comment->replies->first()->is($reply))->toBeTrue()
        ->and($reply->direction)->toBe(MessageDirection::Outbound);
});

test('open means inbound, not answered, not resolved and not removed', function (): void {
    $conversation = InboxConversation::factory()->create();
    $open = InboxMessage::factory()->for($conversation, 'conversation')->create();
    InboxMessage::factory()->for($conversation, 'conversation')->create(['answered_at' => now()]);
    InboxMessage::factory()->for($conversation, 'conversation')->create(['resolved_at' => now()]);
    InboxMessage::factory()->for($conversation, 'conversation')->create(['removed_at' => now()]);
    InboxMessage::factory()->for($conversation, 'conversation')->outbound()->create();

    expect(InboxMessage::query()->open()->pluck('id')->all())->toBe([$open->id]);
});

test('deleting the channel deletes its inbox rows', function (): void {
    $conversation = InboxConversation::factory()->create();
    InboxMessage::factory()->for($conversation, 'conversation')->create();

    $conversation->socialAccount->delete();

    expect(InboxConversation::query()->count())->toBe(0)
        ->and(InboxMessage::query()->count())->toBe(0);
});

test('a bluesky channel always has inbox access', function (): void {
    expect(SocialAccount::factory()->bluesky()->create()->hasInboxCommentAccess())->toBeTrue();
});

test('a channel knows a comment conversation only with its post and any other only with its subject', function (): void {
    $account = SocialAccount::factory()->instagram()->create();
    $post = Post::factory()->forAccount($account)->published()->create(['platform_post_id' => 'post-1']);
    $conversation = fn (ConversationKind $kind, string $id, array $attributes) => InboxConversation::factory()->create([
        'social_account_id' => $account->id,
        'workspace_id' => $account->workspace_id,
        'kind' => $kind,
        'platform_conversation_id' => $id,
        ...$attributes,
    ]);
    $conversation(ConversationKind::Comment, 'post-1', ['post_id' => $post->id]);
    $conversation(ConversationKind::Comment, 'post-2', ['post_id' => null]);
    $conversation(ConversationKind::Mention, 'media-1', ['subject_url' => 'https://www.instagram.com/p/abc/']);
    $conversation(ConversationKind::Mention, 'media-2', ['subject_url' => null]);

    $isStored = fn (SocialAccount $channel, ConversationKind $kind, string $id): bool => InboxConversation::query()
        ->where('social_account_id', $channel->id)
        ->wherePlatformId($id)
        ->storedWithSubject($kind)
        ->exists();

    expect($isStored($account, ConversationKind::Comment, 'post-1'))->toBeTrue()
        ->and($isStored($account, ConversationKind::Comment, 'post-2'))->toBeFalse()
        ->and($isStored($account, ConversationKind::Mention, 'media-1'))->toBeTrue()
        ->and($isStored($account, ConversationKind::Mention, 'media-2'))->toBeFalse()
        ->and($isStored($account, ConversationKind::Mention, 'post-1'))->toBeFalse()
        ->and($isStored(SocialAccount::factory()->create(), ConversationKind::Comment, 'post-1'))->toBeFalse();
});
