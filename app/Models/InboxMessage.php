<?php

declare(strict_types=1);

namespace App\Models;

use App\Actions\Media\DeleteOwnedMedia;
use App\Casts\ReplyTargetCast;
use App\Dto\Inbox\ReplyTarget\InstagramReplyTarget;
use App\Enums\Inbox\DeliveryError;
use App\Enums\Inbox\DeliveryStatus;
use App\Enums\Inbox\MessageDirection;
use App\Enums\Inbox\ReviewReplyState;
use App\Enums\Post\Origin;
use App\Support\Inbox\HoldsInboxMedia;
use App\Support\Inbox\InboxMediaSlots;
use App\Support\Inbox\PlatformIdHash;
use Carbon\CarbonInterface;
use Database\Factories\InboxMessageFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Query\Builder as QueryBuilder;

class InboxMessage extends Model implements HoldsInboxMedia
{
    /** @use HasFactory<InboxMessageFactory> */
    use HasFactory, HasUuids;

    protected $fillable = [
        'inbox_conversation_id', 'social_account_id',
        'platform_message_id', 'platform_message_hash', 'platform_parent_id', 'platform_parent_hash',
        'parent_id', 'root_id', 'direction', 'origin', 'sent_by_user_id', 'delivery_status', 'delivery_error',
        'author_platform_id', 'author_name', 'author_username', 'author_avatar_path',
        'body', 'media', 'reply_target', 'content', 'reactions', 'policy_violation', 'platform_reply_count', 'platform_updated_at', 'media_storage', 'platform_url', 'platform_created_at', 'observed_at', 'review_reply_state',
        'answered_at', 'resolved_at', 'resolved_by_user_id', 'removed_at', 'hidden_at',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'origin' => Origin::Network->value,
    ];

    protected function casts(): array
    {
        return [
            'direction' => MessageDirection::class,
            'origin' => Origin::class,
            'delivery_status' => DeliveryStatus::class,
            'delivery_error' => DeliveryError::class,
            'review_reply_state' => ReviewReplyState::class,
            'media' => 'array',
            'reply_target' => ReplyTargetCast::class,
            'content' => 'array',
            'reactions' => 'array',
            'reaction_times' => 'array',
            'media_storage' => 'array',
            'platform_reply_count' => 'integer',
            'platform_updated_at' => 'datetime',
            'platform_created_at' => 'datetime',
            'observed_at' => 'datetime',
            'delivery_attempted_at' => 'datetime',
            'answered_at' => 'datetime',
            'resolved_at' => 'datetime',
            'removed_at' => 'datetime',
            'hidden_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::deleting(fn (InboxMessage $message) => DeleteOwnedMedia::forInboxMessages([$message->id]));
    }

    public function media(): MorphMany
    {
        return $this->morphMany(Media::class, 'mediable');
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(InboxConversation::class, 'inbox_conversation_id');
    }

    public function socialAccount(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function replies(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function threadMessages(): HasMany
    {
        return $this->hasMany(self::class, 'root_id');
    }

    public function sentBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by_user_id');
    }

    public function canRetry(): bool
    {
        if ($this->direction !== MessageDirection::Outbound || $this->delivery_status !== DeliveryStatus::Failed) {
            return false;
        }

        return $this->delivery_error !== DeliveryError::Unconfirmed;
    }

    public function acceptsReplies(): bool
    {
        if (! $this->reply_target instanceof InstagramReplyTarget) {
            return true;
        }

        return ! $this->reply_target->tagged;
    }

    public function isOpen(): bool
    {
        return $this->direction === MessageDirection::Inbound
            && blank($this->answered_at)
            && blank($this->resolved_at)
            && blank($this->removed_at);
    }

    protected function platformMessageId(): Attribute
    {
        return Attribute::make(set: fn (?string $platformId): array => [
            'platform_message_id' => $platformId,
            'platform_message_hash' => transform($platformId, PlatformIdHash::of(...)),
        ]);
    }

    protected function platformParentId(): Attribute
    {
        return Attribute::make(set: fn (?string $platformId): array => [
            'platform_parent_id' => $platformId,
            'platform_parent_hash' => transform($platformId, PlatformIdHash::of(...)),
        ]);
    }

    /**
     * @param  Builder<self>  $query
     */
    public function scopeWherePlatformId(Builder $query, string $platformId): Builder
    {
        return $query->where('platform_message_hash', PlatformIdHash::of($platformId));
    }

    /**
     * @param  Builder<self>  $query
     * @param  list<string>  $platformIds
     */
    public function scopeWherePlatformIds(Builder $query, array $platformIds): Builder
    {
        return $query->whereIn('platform_message_hash', PlatformIdHash::ofEach($platformIds));
    }

    /**
     * Messages of threads whose every message is older than the cutoff, so a
     * thread is pruned as a whole.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeInThreadsOlderThan(Builder $query, CarbonInterface $cutoff): Builder
    {
        return $query
            ->where('platform_created_at', '<', $cutoff)
            ->whereNotExists(fn (QueryBuilder $newer) => $newer->selectRaw('1')
                ->from('inbox_messages as newer')
                ->whereRaw('(newer.id = COALESCE(inbox_messages.root_id, inbox_messages.id) OR newer.root_id = COALESCE(inbox_messages.root_id, inbox_messages.id))')
                ->where(fn (QueryBuilder $kept) => $kept->where('newer.platform_created_at', '>=', $cutoff)->orWhereNull('newer.platform_created_at')));
    }

    /**
     * Messages the network still has: a removed one stays stored (for the
     * counts, a removal arriving before its message, a review reply sent
     * again) but is never listed.
     *
     * @param  Builder<self>  $query
     */
    public function scopeNotRemoved(Builder $query): Builder
    {
        return $query->whereNull('removed_at');
    }

    /** @param Builder<self> $query */
    public function scopeInbound(Builder $query): Builder
    {
        return $query->where('direction', MessageDirection::Inbound->value);
    }

    /** @param Builder<self> $query */
    public function scopeUnresolvedInbound(Builder $query): Builder
    {
        return $query->inbound()->whereNull('resolved_at')->notRemoved();
    }

    /** @param Builder<self> $query */
    public function scopeInThread(Builder $query, string $rootId): Builder
    {
        return $query->where(fn (Builder $thread) => $thread->whereKey($rootId)->orWhere('root_id', $rootId));
    }

    public function threadRootId(): string
    {
        return $this->root_id ?? $this->id;
    }

    /**
     * Replies that count as an answer: sent, still on the network and not
     * rejected by Google's moderation.
     *
     * @param  Builder<self>  $query
     */
    public function scopeCountsAsAnswer(Builder $query): Builder
    {
        return $query
            ->where('direction', MessageDirection::Outbound->value)
            ->notRemoved()
            ->where(fn (Builder $delivery) => $delivery->whereNull('delivery_status')->orWhere('delivery_status', DeliveryStatus::Sent->value))
            ->where(fn (Builder $state) => $state->whereNull('review_reply_state')->orWhere('review_reply_state', '!=', ReviewReplyState::Rejected->value));
    }

    /** @param Builder<self> $query */
    public function scopeVisibleIn(Builder $query, Workspace $workspace): Builder
    {
        return $query->whereHas('conversation', fn (Builder $conversations) => $conversations->visibleIn($workspace));
    }

    /** @param Builder<self> $query */
    public function scopeWithThread(Builder $query): Builder
    {
        return $query->with([
            'threadMessages' => fn (HasMany $thread) => $thread->notRemoved()->orderBy('platform_created_at')->orderBy('id'),
            'threadMessages.sentBy',
        ]);
    }

    /** @param Builder<self> $query */
    public function scopeRoots(Builder $query): Builder
    {
        return $query->whereNull('parent_id');
    }

    /** @param Builder<self> $query */
    public function scopeAnswered(Builder $query): Builder
    {
        return $query->whereNotNull('answered_at');
    }

    /** @param Builder<self> $query */
    public function scopeResolved(Builder $query): Builder
    {
        return $query->whereNotNull('resolved_at');
    }

    /** @param Builder<self> $query */
    public function scopeOpen(Builder $query): Builder
    {
        return $query
            ->inbound()
            ->whereNull('answered_at')
            ->whereNull('resolved_at')
            ->notRemoved();
    }

    /**
     * One row of comment score totals: every message, the answered ones, and
     * for each day (UTC bounds of a local day) whether a message arrived that
     * day and whether one of those was answered the same day.
     *
     * @param  Builder<self>  $query
     * @param  list<array{0: CarbonInterface, 1: CarbonInterface}>  $days
     */
    public function scopeSelectScoreTotals(Builder $query, array $days): Builder
    {
        $query->selectRaw('COUNT(*) as comments_count, COUNT(answered_at) as answered_count');

        foreach (collect($days)->values() as $index => [$start, $end]) {
            $query->selectRaw(
                "MAX(CASE WHEN platform_created_at >= ? AND platform_created_at < ? THEN 1 ELSE 0 END) as day_{$index}_comments",
                [$start->utc(), $end->utc()],
            )->selectRaw(
                "MAX(CASE WHEN platform_created_at >= ? AND platform_created_at < ? AND answered_at >= ? AND answered_at < ? THEN 1 ELSE 0 END) as day_{$index}_answered",
                [$start->utc(), $end->utc(), $start->utc(), $end->utc()],
            );
        }

        return $query;
    }

    /**
     * @return array<string, mixed>
     */
    public function inboxMediaSource(): array
    {
        return ['author_avatar_path' => $this->author_avatar_path, 'media' => $this->media ?? [], 'content' => $this->content, 'media_storage' => $this->media_storage];
    }

    /**
     * @param  array<string, mixed>  $source
     * @return list<string>
     */
    public function inboxMediaSlots(array $source): array
    {
        return ['author_avatar_path', ...InboxMediaSlots::itemSlots($source, 'media'), 'content.path', 'content.thumbnail_path'];
    }

    public function inboxConversation(): InboxConversation
    {
        return $this->conversation;
    }
}
