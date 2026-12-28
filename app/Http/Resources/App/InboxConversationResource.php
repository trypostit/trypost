<?php

declare(strict_types=1);

namespace App\Http\Resources\App;

use App\Enums\Post\Origin;
use App\Models\Post;
use App\Support\Inbox\DirectMessageReplyWindow;
use App\Support\Inbox\InboxMediaSlots;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Auth;

class InboxConversationResource extends JsonResource
{
    /**
     * Whether the caller may send in this workspace, read once per request.
     */
    private function callerPublishesDirectly(Request $request): bool
    {
        $user = $request->user() ?? Auth::user();

        if (! $user) {
            return false;
        }

        $key = "inbox.publishes_directly.{$this->resource->workspace_id}";

        if (! $request->attributes->has($key)) {
            $workspace = $user->currentWorkspace?->id === $this->resource->workspace_id ? $user->currentWorkspace : $this->resource->workspace;
            $request->attributes->set($key, $workspace && $user->canPublishDirectlyIn($workspace));
        }

        return (bool) $request->attributes->get($key);
    }

    /**
     * @return array{id: string, origin: ?string, created_by: ?string, created_at: ?string, media: list<array<string, mixed>>}|null
     */
    private static function postPayload(?Post $post): ?array
    {
        if (blank($post)) {
            return null;
        }

        return [
            'id' => $post->id,
            'origin' => $post->origin?->value,
            'created_by' => self::createdBy($post),
            'created_at' => $post->created_at?->toIso8601String(),
            'media' => collect($post->media ?? [])->map(fn (array $item): array => [
                'id' => data_get($item, 'id'),
                'url' => data_get($item, 'url'),
                'type' => data_get($item, 'type'),
                'mime_type' => data_get($item, 'mime_type'),
                'meta' => ['cover_offset_ms' => data_get($item, 'meta.cover_offset_ms')],
            ])->values()->all(),
        ];
    }

    private static function createdBy(Post $post): ?string
    {
        if ($post->origin !== Origin::TryPost) {
            return null;
        }

        return $post->user?->name;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $account = $this->socialAccount;
        $post = $this->resource->relationLoaded('post') ? $this->post : null;
        $subject = $this->resource->subject();

        return [
            'id' => $this->id,
            'kind' => $this->kind?->value,
            'channel' => [
                'id' => $account?->id,
                'platform' => $account?->platform?->value,
                'username' => $account?->username,
                'display_name' => $account?->display_name,
                'avatar_url' => $account?->avatar_url,
            ],
            'subject' => [
                'text' => $subject->text,
                'media' => InboxMediaSlots::itemUrls($subject->media),
                'url' => $subject->url,
                'published_at' => $subject->publishedAt?->toIso8601String(),
            ],
            'post_id' => $this->post_id,
            'post' => self::postPayload($post),
            'participant' => [
                'name' => $this->participant_name,
                'username' => $this->participant_username,
                'avatar_url' => InboxMediaSlots::publicUrl($this->participant_avatar_path),
            ],
            'rating' => $this->rating,
            'open_count' => $this->open_count,
            'is_resolved' => $this->when($this->resource->isDirectMessage(), fn (): ?bool => $this->resource->isResolved()),
            'answered_count' => $this->whenHas('answered_count'),
            'message_count' => $this->message_count,
            'inbound_count' => $this->inbound_count,
            'last_message_at' => $this->last_message_at?->toIso8601String(),
            'last_inbound_at' => $this->last_inbound_at?->toIso8601String(),
            'reply_window_ends_at' => DirectMessageReplyWindow::of($this->resource)->endsAt()?->toIso8601String(),
            'can_send_message' => DirectMessageReplyWindow::of($this->resource)->acceptsMessage() && $this->callerPublishesDirectly($request),
            'last_message' => InboxMessageResource::make($this->whenLoaded('latestMessage')),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
            'messages' => InboxMessageResource::collection($this->whenLoaded('messages')),
        ];
    }
}
