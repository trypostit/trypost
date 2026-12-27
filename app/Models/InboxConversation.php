<?php

declare(strict_types=1);

namespace App\Models;

use App\Dto\MediaItem;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\InboxTab;
use App\Enums\Inbox\MessageDirection;
use App\Enums\Media\Type as MediaType;
use App\Enums\SocialAccount\Platform;
use App\Enums\SocialAccount\Status;
use App\Services\Inbox\Contracts\DirectMessageDriver;
use App\Services\Inbox\InboxDrivers;
use App\Services\Social\ContentSanitizer;
use App\Support\Inbox\HoldsInboxMedia;
use App\Support\Inbox\InboxMediaSlots;
use App\Support\Inbox\PlatformIdHash;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Database\Factories\InboxConversationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Arr;

class InboxConversation extends Model implements HoldsInboxMedia
{
    /** @use HasFactory<InboxConversationFactory> */
    use HasFactory, HasUuids;

    protected $fillable = [
        'workspace_id', 'social_account_id', 'analytics_publication_id', 'kind',
        'platform_conversation_id', 'platform_conversation_hash',
        'subject_text', 'subject_media', 'subject_url', 'subject_published_at', 'post_id',
        'participant_name', 'participant_username', 'participant_avatar_path', 'rating', 'meta',
        'open_count', 'message_count', 'inbound_count', 'last_message_at', 'last_inbound_at', 'notified_at', 'reply_window_ends_at',
    ];

    protected function casts(): array
    {
        return [
            'kind' => ConversationKind::class,
            'subject_media' => 'array',
            'meta' => 'array',
            'subject_published_at' => 'datetime',
            'last_message_at' => 'datetime',
            'last_inbound_at' => 'datetime',
            'notified_at' => 'datetime',
            'reply_window_ends_at' => 'datetime',
            'open_count' => 'integer',
            'message_count' => 'integer',
            'inbound_count' => 'integer',
            'rating' => 'integer',
        ];
    }

    /**
     * Every message the person wrote is resolved; null until
     * `withExists('unresolvedInboundMessages')` loaded the check.
     */
    public function isResolved(): ?bool
    {
        if (! Arr::has($this->getAttributes(), 'unresolved_inbound_messages_exists')) {
            return null;
        }

        if ($this->unresolved_inbound_messages_exists) {
            return false;
        }

        return $this->inbound_count > 0;
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeWithCardPost(Builder $query): void
    {
        $query->with(self::cardPostRelations());
    }

    public function loadCardPost(): static
    {
        return $this->loadMissing(self::cardPostRelations());
    }

    /**
     * @return array<int|string, string|Closure(BelongsTo<Post, self>): void>
     */
    private static function cardPostRelations(): array
    {
        return [
            'post' => fn (BelongsTo $post) => $post->select(['id', 'origin', 'user_id', 'created_at', 'media', 'content', 'platform_url', 'published_at']),
            'post.user:id,name',
        ];
    }

    protected function platformConversationId(): Attribute
    {
        return Attribute::make(set: fn (string $platformId): array => [
            'platform_conversation_id' => $platformId,
            'platform_conversation_hash' => PlatformIdHash::of($platformId),
        ]);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeWherePlatformId(Builder $query, string $platformId): void
    {
        $query->where('platform_conversation_hash', PlatformIdHash::of($platformId));
    }

    /**
     * @param  Builder<self>  $query
     * @param  list<string>  $platformIds
     */
    public function scopeWherePlatformIds(Builder $query, array $platformIds): void
    {
        $query->whereIn('platform_conversation_hash', PlatformIdHash::ofEach($platformIds));
    }

    /**
     * Conversations kept with what they are about: a comment conversation
     * under its post, any other with its subject read.
     *
     * @param  Builder<self>  $query
     */
    public function scopeStoredWithSubject(Builder $query, ConversationKind $kind): void
    {
        $query->where('kind', $kind)->whereNotNull($kind->subjectColumn());
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function socialAccount(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class);
    }

    public function analyticsPublication(): BelongsTo
    {
        return $this->belongsTo(AnalyticsPublication::class);
    }

    /** @return BelongsTo<Post, $this> */
    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    /**
     * What the conversation is about. A comment conversation reads its post
     * (eager load `post` with content, media, platform_url and published_at);
     * a mention keeps the third-party post it was read with.
     *
     * @return array{text: ?string, media: list<array<string, mixed>>, url: ?string, published_at: ?CarbonInterface}
     */
    public function subject(): array
    {
        $post = $this->subjectPost();

        if (filled($post)) {
            return [
                'text' => app(ContentSanitizer::class)->plainText((string) $post->content),
                'media' => $post->media_items
                    ->filter(fn (MediaItem $item): bool => $item->isImage())
                    ->map(fn (MediaItem $item): array => ['type' => MediaType::Image->value, 'path' => $item->path])
                    ->values()
                    ->all(),
                'url' => $post->platform_url,
                'published_at' => $post->published_at,
            ];
        }

        return [
            'text' => $this->subject_text,
            'media' => collect($this->subject_media)->values()->all(),
            'url' => $this->subject_url,
            'published_at' => $this->subject_published_at,
        ];
    }

    private function subjectPost(): ?Post
    {
        if ($this->kind !== ConversationKind::Comment || blank($this->post_id)) {
            return null;
        }

        if ($this->relationLoaded('post')) {
            return $this->post;
        }

        return $this->post()->first();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(InboxMessage::class);
    }

    public function unresolvedInboundMessages(): HasMany
    {
        return $this->messages()
            ->where('direction', MessageDirection::Inbound)
            ->whereNull('resolved_at')
            ->whereNull('removed_at');
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(InboxMessage::class)->orderByDesc('platform_created_at')->orderByDesc('id')->limit(1);
    }

    public function directMessageDriver(): ?DirectMessageDriver
    {
        if (! $this->isDirectMessage()) {
            return null;
        }

        $driver = app(InboxDrivers::class)->forAccount($this->loadMissing('socialAccount')->socialAccount);

        if (! $driver instanceof DirectMessageDriver) {
            return null;
        }

        return $driver;
    }

    /**
     * A direct message can go out now on this conversation: its channel is
     * connected with the messages permission and the network's window is open.
     */
    public function acceptsMessage(): bool
    {
        $account = $this->socialAccount;

        if (! $this->isDirectMessage() || blank($account) || $account->status !== Status::Connected) {
            return false;
        }

        if (! $account->platform->isInboxKindEnabled(ConversationKind::DirectMessage) || ! $account->hasInboxAccessFor(ConversationKind::DirectMessage)) {
            return false;
        }

        return $this->isReplyWindowOpen();
    }

    /**
     * Until when the network accepts an answer, read now from the person's
     * last message, never from the stored column, which only caches it.
     */
    public function liveReplyWindowEndsAt(): ?CarbonImmutable
    {
        return $this->directMessageDriver()?->replyWindowEndsAt($this->last_inbound_at?->toImmutable());
    }

    /**
     * A network with a window accepts an answer only inside it; a
     * conversation the person never wrote in has none.
     */
    public function isReplyWindowOpen(): bool
    {
        $driver = $this->directMessageDriver();

        if (! $driver) {
            return false;
        }

        if (! $driver->hasReplyWindow()) {
            return true;
        }

        return (bool) $this->liveReplyWindowEndsAt()?->isFuture();
    }

    /**
     * A direct message conversation: its messages have no parent and no root,
     * and an answer covers every earlier message of the conversation.
     */
    public function isDirectMessage(): bool
    {
        return $this->kind === ConversationKind::DirectMessage;
    }

    /**
     * Conversations of every tab, each under its own tab's rule.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleIn(Builder $query, Workspace $workspace): Builder
    {
        return $query->where(fn (Builder $tabs) => collect(InboxTab::cases())->each(
            fn (InboxTab $tab) => $tabs->orWhere(fn (Builder $visible) => $visible->visibleInTab($workspace, $tab)),
        ));
    }

    public function isVisible(): bool
    {
        return (bool) $this->socialAccount?->platform->isInboxKindEnabled($this->kind);
    }

    /**
     * Conversations of one inbox tab; mentions and direct messages also need
     * their network's mentions or messages turned on.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleInTab(Builder $query, Workspace $workspace, InboxTab $tab): Builder
    {
        $platforms = collect(Platform::inboxNetworkValues())->filter(fn (string $value): bool => $tab->isSyncedOn(Platform::from($value)))->values()->all();

        return $query
            ->where('workspace_id', $workspace->id)
            ->whereIn('kind', $tab->kindValues())
            ->whereHas('socialAccount', fn (Builder $accounts) => $accounts->whereIn('platform', $platforms));
    }

    /**
     * @return array<string, mixed>
     */
    public function inboxMediaSource(): array
    {
        return ['participant_avatar_path' => $this->participant_avatar_path, 'subject_media' => $this->subject_media ?? [], 'meta' => $this->meta ?? []];
    }

    /**
     * A conversation linked to a post shows the post's own media, so its
     * subject media is never copied.
     *
     * @param  array<string, mixed>  $source
     * @return list<string>
     */
    public function inboxMediaSlots(array $source): array
    {
        if (filled($this->post_id)) {
            return ['participant_avatar_path'];
        }

        return ['participant_avatar_path', ...InboxMediaSlots::itemSlots($source, 'subject_media')];
    }

    public function inboxMediaOwnerColumn(): string
    {
        return 'inbox_conversation_id';
    }

    public function inboxConversationKey(): string
    {
        return $this->id;
    }

    public function inboxWorkspaceId(): ?string
    {
        return $this->workspace_id;
    }
}
