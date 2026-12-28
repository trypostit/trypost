<?php

declare(strict_types=1);

namespace App\Http\Resources\Api;

use App\Actions\Inbox\DeleteInboxReply;
use App\Enums\GoogleBusiness\PolicyViolation;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\MessageDirection;
use App\Enums\Inbox\ReviewReplyState;
use App\Models\InboxConversation;
use App\Models\SocialAccount;
use App\Support\Inbox\InboxMediaSlots;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InboxMessageResource extends JsonResource
{
    /**
     * The message's channel, whose picture every message it wrote shows; read
     * once per channel and request when the relation is not loaded.
     */
    private function channel(Request $request): SocialAccount
    {
        if ($this->resource->relationLoaded('socialAccount')) {
            return $this->socialAccount;
        }

        $key = "inbox.channel.{$this->social_account_id}";

        if (! $request->attributes->has($key)) {
            $request->attributes->set($key, SocialAccount::query()->findOrFail($this->social_account_id));
        }

        return $request->attributes->get($key);
    }

    /**
     * The message's conversation, read once per conversation and request when
     * the relation is not loaded.
     */
    private function conversationOf(Request $request): ?InboxConversation
    {
        if ($this->resource->relationLoaded('conversation')) {
            return $this->conversation;
        }

        $key = "inbox.conversation.{$this->inbox_conversation_id}";

        if (! $request->attributes->has($key)) {
            $request->attributes->set($key, InboxConversation::query()->find($this->inbox_conversation_id));
        }

        return $request->attributes->get($key);
    }

    /**
     * The channel's picture for what it wrote, the participant's for every
     * message of a direct conversation, and the author's own elsewhere.
     */
    private function avatarUrl(Request $request): ?string
    {
        if ($this->direction === MessageDirection::Outbound) {
            return $this->channel($request)->avatar_url;
        }

        $conversation = $this->conversationOf($request);

        if ($conversation?->kind === ConversationKind::DirectMessage) {
            return InboxMediaSlots::publicUrl($conversation->participant_avatar_path);
        }

        return InboxMediaSlots::publicUrl($this->author_avatar_path);
    }

    private function isInConversationOfKind(Request $request, ConversationKind $kind): bool
    {
        return $this->conversationOf($request)?->kind === $kind;
    }

    private function rejectionReason(): ?string
    {
        if ($this->review_reply_state !== ReviewReplyState::Rejected) {
            return null;
        }

        return PolicyViolation::fromApi($this->policy_violation)->rejectionReason()->message();
    }

    /** @return array{id: string, name: string}|null */
    private function sentByMember(): ?array
    {
        if (! $this->relationLoaded('sentBy')) {
            return null;
        }

        if (blank($this->sentBy)) {
            return null;
        }

        return ['id' => $this->sentBy->id, 'name' => $this->sentBy->name];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'conversation_id' => $this->inbox_conversation_id,
            'parent_id' => $this->parent_id,
            'root_id' => $this->root_id,
            'direction' => $this->direction?->value,
            'origin' => $this->origin?->value,
            'author' => [
                'name' => $this->author_name,
                'username' => $this->author_username,
                'avatar_url' => $this->avatarUrl($request),
            ],
            'body' => $this->body,
            'media' => InboxMediaSlots::itemUrls($this->media),
            'has_pending_media' => InboxMediaSlots::hasPendingContent($this->resource),
            'platform_url' => $this->platform_url,
            'platform_created_at' => $this->platform_created_at?->toIso8601String(),
            'delivery_status' => $this->delivery_status?->value,
            'delivery_error' => $this->delivery_error?->message($this->channel($request)->platform),
            'delivery_error_code' => $this->delivery_error?->value,
            'can_retry' => $this->canRetry(),
            'can_delete' => DeleteInboxReply::allows($this->resource, $this->channel($request)),
            'sent_by' => $this->sentByMember(),
            'answered_at' => $this->answered_at?->toIso8601String(),
            'resolved_at' => $this->resolved_at?->toIso8601String(),
            'removed_at' => $this->removed_at?->toIso8601String(),
            'hidden_at' => $this->hidden_at?->toIso8601String(),
            'is_open' => $this->isOpen(),
            'accepts_replies' => $this->acceptsReplies(),
            $this->mergeWhen($this->isInConversationOfKind($request, ConversationKind::DirectMessage), fn (): array => [
                'content' => InboxMediaSlots::contentUrls($this->content),
                'reactions' => collect((array) $this->reactions)->pluck('emoji')->values()->all(),
            ]),
            $this->mergeWhen($this->isInConversationOfKind($request, ConversationKind::Review), fn (): array => [
                'review_reply_state' => $this->review_reply_state?->value,
                'policy_violation' => $this->policy_violation,
                'rejection_reason' => $this->rejectionReason(),
            ]),
            'is_subject' => $this->when(
                $this->relationLoaded('conversation') && filled($this->conversation),
                fn (): bool => $this->platform_message_hash === $this->conversation->platform_conversation_hash,
            ),
            'replies' => self::collection($this->whenLoaded('replies')),
            'thread' => self::collection($this->whenLoaded('threadMessages')),
            'conversation' => InboxConversationResource::make($this->whenLoaded('conversation')),
        ];
    }
}
