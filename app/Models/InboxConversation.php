<?php

declare(strict_types=1);

namespace App\Models;

use App\Actions\Media\DeleteOwnedMedia;
use App\Casts\ReplyTargetCast;
use App\Dto\Inbox\InboxSubject;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\InboxTab;
use App\Enums\Inbox\OutboundMessageKind;
use App\Services\Inbox\InboxDrivers;
use App\Support\Inbox\HoldsInboxMedia;
use App\Support\Inbox\InboxMediaSlots;
use App\Support\Inbox\PlatformIdHash;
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
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Arr;

class InboxConversation extends Model implements HoldsInboxMedia
{
    /** @use HasFactory<InboxConversationFactory> */
    use HasFactory, HasUuids;

    protected $fillable = [
        'workspace_id', 'social_account_id', 'analytics_publication_id', 'kind',
        'platform_conversation_id', 'platform_conversation_hash',
        'subject_text', 'subject_media', 'subject_url', 'subject_published_at', 'post_id',
        'participant_name', 'participant_username', 'participant_avatar_path', 'rating', 'reply_target', 'media_storage',
        'open_count', 'message_count', 'inbound_count', 'last_message_at', 'last_inbound_at', 'notified_at', 'reply_window_ends_at',
    ];

    protected function casts(): array
    {
        return [
            'kind' => ConversationKind::class,
            'subject_media' => 'array',
            'reply_target' => ReplyTargetCast::class,
            'media_storage' => 'array',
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
     * Its messages go by the database cascade, which fires no model event, so
     * their copies are deleted here with the conversation's own.
     */
    protected static function booted(): void
    {
        static::deleting(function (InboxConversation $conversation): void {
            DeleteOwnedMedia::forInboxMessages($conversation->messages()->pluck('id')->all());
            DeleteOwnedMedia::forInboxConversations([$conversation->id]);
        });
    }

    protected function platformConversationId(): Attribute
    {
        return Attribute::make(set: fn (string $platformId): array => [
            'platform_conversation_id' => $platformId,
            'platform_conversation_hash' => PlatformIdHash::of($platformId),
        ]);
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

    public function media(): MorphMany
    {
        return $this->morphMany(Media::class, 'mediable');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(InboxMessage::class);
    }

    public function unresolvedInboundMessages(): HasMany
    {
        return $this->messages()->unresolvedInbound();
    }

    public function latestMessage(): HasOne
    {
        return $this->hasOne(InboxMessage::class)->orderByDesc('platform_created_at')->orderByDesc('id')->limit(1);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeWithCardPost(Builder $query): void
    {
        $query->with(self::cardPostRelations());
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
        $query->where('kind', $kind)->whereNotNull(self::subjectColumn($kind));
    }

    private static function subjectColumn(ConversationKind $kind): string
    {
        return match ($kind) {
            ConversationKind::Comment => 'post_id',
            ConversationKind::Review, ConversationKind::Mention, ConversationKind::DirectMessage => 'subject_url',
        };
    }

    /** @param Builder<self> $query */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('open_count', '>', 0);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeVisibleIn(Builder $query, Workspace $workspace): Builder
    {
        return $query->where(fn (Builder $tabs) => collect(InboxTab::cases())->each(
            fn (InboxTab $tab) => $tabs->orWhere(fn (Builder $visible) => $visible->visibleInTab($workspace, $tab)),
        ));
    }

    /**
     * Conversations of one inbox tab; mentions and direct messages also need
     * their network's mentions or messages turned on.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleInTab(Builder $query, Workspace $workspace, InboxTab $tab): Builder
    {
        $platforms = app(InboxDrivers::class)->networksReadingTab($tab);

        return $query
            ->where('workspace_id', $workspace->id)
            ->whereIn('kind', $tab->kindValues())
            ->whereHas('socialAccount', fn (Builder $accounts) => $accounts->whereIn('platform', $platforms));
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
     * A direct message conversation: its messages have no parent and no root,
     * and an answer covers every earlier message of the conversation.
     */
    public function isDirectMessage(): bool
    {
        return $this->kind === ConversationKind::DirectMessage;
    }

    public function outboundKind(): OutboundMessageKind
    {
        if ($this->isDirectMessage()) {
            return OutboundMessageKind::DirectMessage;
        }

        return OutboundMessageKind::Reply;
    }

    public function isVisible(): bool
    {
        $platform = $this->socialAccount?->platform;

        if (blank($platform)) {
            return false;
        }

        return app(InboxDrivers::class)->readsKind($platform, $this->kind);
    }

    /**
     * What the conversation is about. A comment conversation reads its post
     * (eager load `post` with content, media, platform_url and published_at);
     * a mention keeps the third-party post it was read with.
     */
    public function subject(): InboxSubject
    {
        $post = $this->subjectPost();

        if (filled($post)) {
            return InboxSubject::fromPost($post);
        }

        return InboxSubject::fromConversation($this);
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

    /**
     * @return array<string, mixed>
     */
    public function inboxMediaSource(): array
    {
        return ['participant_avatar_path' => $this->participant_avatar_path, 'subject_media' => $this->subject_media ?? [], 'media_storage' => $this->media_storage];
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

    public function inboxConversation(): InboxConversation
    {
        return $this;
    }
}
