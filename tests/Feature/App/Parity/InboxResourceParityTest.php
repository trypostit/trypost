<?php

declare(strict_types=1);

use App\Actions\Inbox\ShowInboxConversation;
use App\Actions\Inbox\UpsertInboxMessage;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\DeliveryError;
use App\Enums\Inbox\DeliveryStatus;
use App\Enums\Inbox\MessageDirection;
use App\Enums\Inbox\ReviewReplyState;
use App\Http\Resources\Api\InboxCannedResponseResource as ApiInboxCannedResponseResource;
use App\Http\Resources\Api\InboxConversationResource as ApiInboxConversationResource;
use App\Http\Resources\Api\InboxMessageResource as ApiInboxMessageResource;
use App\Http\Resources\Api\InboxScoreResource as ApiInboxScoreResource;
use App\Http\Resources\App\InboxCannedResponseResource;
use App\Http\Resources\App\InboxConversationResource;
use App\Http\Resources\App\InboxMessageResource;
use App\Http\Resources\App\InboxScoreResource;
use App\Models\InboxCannedResponse;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\Post;
use App\Models\SocialAccount;

beforeEach(function (): void {
    setInboxNetworksEnabled(true);
    $this->channel = SocialAccount::factory()->bluesky()->create();
    $this->user = $this->channel->workspace->owner;
    $this->user->update(['current_workspace_id' => $this->channel->workspace_id]);
    $this->actingAs($this->user);
});

test('the inbox web resources return what the api resources return', function (string $web, string $api, Closure $resource): void {
    $model = $resource->call($this);

    $webPayload = $web::make($model)->response(request())->getData(true);

    expect($webPayload)->toEqual($api::make($model)->response(request())->getData(true))
        ->and($webPayload)->not->toBeEmpty();
})->with([
    'message' => [InboxMessageResource::class, ApiInboxMessageResource::class, function (): InboxMessage {
        $conversation = InboxConversation::factory()->linkedTo(Post::factory()->forAccount($this->channel)->published()->create())->create(['social_account_id' => $this->channel->id]);
        $comment = InboxMessage::factory()->for($conversation, 'conversation')->create(['reactions' => [['emoji' => '❤️', 'user_id' => 'fan']]]);
        InboxMessage::factory()->for($conversation, 'conversation')->sentFromTryPost()->create([
            'parent_id' => $comment->id,
            'root_id' => $comment->id,
            'sent_by_user_id' => $this->user->id,
            'delivery_status' => DeliveryStatus::Failed,
            'delivery_error' => DeliveryError::Failed,
        ]);

        return $comment->load(['conversation', 'threadMessages.sentBy', 'socialAccount']);
    }],
    'rejected review reply' => [InboxMessageResource::class, ApiInboxMessageResource::class, function (): InboxMessage {
        $channel = SocialAccount::factory()->googleBusiness()->create(['workspace_id' => $this->channel->workspace_id]);
        $conversation = InboxConversation::factory()->create(['social_account_id' => $channel->id, 'kind' => ConversationKind::Review]);

        return InboxMessage::factory()->for($conversation, 'conversation')->outbound()->create([
            'review_reply_state' => ReviewReplyState::Rejected,
            'policy_violation' => 'OFF_TOPIC',
        ])->load('conversation');
    }],
    'comment with replies' => [InboxMessageResource::class, ApiInboxMessageResource::class, function (): InboxMessage {
        $conversation = InboxConversation::factory()->linkedTo(Post::factory()->forAccount($this->channel)->published()->create())->create(['social_account_id' => $this->channel->id]);
        $comment = InboxMessage::factory()->for($conversation, 'conversation')->create();
        InboxMessage::factory()->for($conversation, 'conversation')->sentFromTryPost()->create([
            'parent_id' => $comment->id,
            'root_id' => $comment->id,
            'sent_by_user_id' => $this->user->id,
        ]);

        return $comment->load(['conversation', 'replies.sentBy']);
    }],
    'conversation' => [InboxConversationResource::class, ApiInboxConversationResource::class, function (): InboxConversation {
        $conversation = InboxConversation::factory()->linkedTo(Post::factory()->forAccount($this->channel)->published()->create())->create(['social_account_id' => $this->channel->id]);
        InboxMessage::factory()->for($conversation, 'conversation')->create();

        return ShowInboxConversation::execute($conversation)->load('messages');
    }],
    'direct message conversation' => [InboxConversationResource::class, ApiInboxConversationResource::class, function (): InboxConversation {
        fakeDirectMessageDriver();
        $channel = SocialAccount::factory()->instagram()->withDirectMessageScopes()->create(['workspace_id' => $this->channel->workspace_id]);
        UpsertInboxMessage::execute($channel, incomingDirectMessage('m1', at: now()->subHour()));
        UpsertInboxMessage::execute($channel, incomingDirectMessage('m2', MessageDirection::Outbound, now()->subMinutes(30)));

        return ShowInboxConversation::execute(InboxConversation::query()->where('social_account_id', $channel->id)->sole());
    }],
    'score' => [InboxScoreResource::class, ApiInboxScoreResource::class, fn (): array => [
        'score' => 80,
        'level' => 'good',
        'response_rate' => 90,
        'response_speed' => 70,
        'consistency' => 60,
        'comments_count' => 10,
        'answered_count' => 9,
        'starts_at' => now()->subDays(30)->toIso8601String(),
        'ends_at' => now()->toIso8601String(),
        'timezone' => 'UTC',
    ]],
    'canned response' => [InboxCannedResponseResource::class, ApiInboxCannedResponseResource::class, fn (): InboxCannedResponse => InboxCannedResponse::factory()->create(['workspace_id' => $this->user->current_workspace_id])],
]);
