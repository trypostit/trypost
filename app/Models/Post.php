<?php

declare(strict_types=1);

namespace App\Models;

use App\Actions\Media\SyncOwnedMedia;
use App\Dto\MediaItem;
use App\Enums\Media\Type;
use App\Enums\Post\CreatedVia;
use App\Enums\Post\Origin;
use App\Enums\Post\PublishStatus;
use App\Enums\Post\QueuePosition;
use App\Enums\Post\RecurrenceFrequency;
use App\Enums\Post\ScheduleMode;
use App\Enums\Post\Status as PostStatus;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Platform;
use App\Enums\TikTok\PrivacyLevel;
use App\Exceptions\Social\ErrorCategory;
use App\Observers\PostObserver;
use App\Support\Media\MediaCopyBatch;
use App\Support\Social\PublishCheckpoint;
use Carbon\CarbonInterface;
use Database\Factories\PostFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

#[ObservedBy([PostObserver::class])]
class Post extends Model
{
    /** @use HasFactory<PostFactory> */
    use HasFactory, HasUuids;

    public const int CONTENT_MAX_LENGTH = SocialAccount::X_LONG_POST_LENGTH;

    protected $fillable = [
        'workspace_id',
        'post_group_id',
        'user_id',
        'content',
        'media',
        'status',
        'schedule_mode',
        'recurrence_interval',
        'recurrence_frequency',
        'recurrence_remaining',
        'recurrence_anchor_at',
        'recurrence_origin_at',
        'created_via',
        'origin',
        'repurpose_item_id',
        'scheduled_at',
        'published_at',
        'approval_requested_at',
        'approval_requested_by',
        'approved_by',
        'approved_at',
        'approval_queue_position',
        'platform',
        'content_type',
        'platform_name',
        'platform_username',
        'platform_avatar',
        'meta',
        'platform_url',
        'error_message',
        'error_context',
        'thread_reply_ids',
        'submitted_at',
        'last_reconciled_at',
        'connection_warning_sent_at',
        'retry_at',
        'publication_updated_at',
    ];

    /**
     * @var list<string>
     */
    protected $hidden = [
        'error_context',
        'scheduled_before_media_checks',
        'last_reconciled_at',
        'connection_warning_sent_at',
        'publication_updated_at',
        'platform_avatar',
    ];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'origin' => Origin::DEFAULT->value,
        'publish_status' => PublishStatus::DEFAULT->value,
    ];

    protected function casts(): array
    {
        return [
            'status' => PostStatus::class,
            'schedule_mode' => ScheduleMode::class,
            'recurrence_interval' => 'integer',
            'recurrence_frequency' => RecurrenceFrequency::class,
            'recurrence_remaining' => 'integer',
            'recurrence_anchor_at' => 'datetime',
            'recurrence_origin_at' => 'datetime',
            'created_via' => CreatedVia::class,
            'origin' => Origin::class,
            'media' => 'array',
            'scheduled_at' => 'datetime',
            'published_at' => 'datetime',
            'approval_requested_at' => 'datetime',
            'approved_at' => 'datetime',
            'approval_queue_position' => QueuePosition::class,
            'publish_status' => PublishStatus::class,
            'platform' => Platform::class,
            'content_type' => ContentType::class,
            'meta' => 'array',
            'error_context' => 'array',
            'thread_reply_ids' => 'array',
            'submitted_at' => 'datetime',
            'last_reconciled_at' => 'datetime',
            'connection_warning_sent_at' => 'datetime',
            'retry_at' => 'datetime',
            'publication_updated_at' => 'datetime',
            'scheduled_before_media_checks' => 'boolean',
        ];
    }

    /**
     * Get media items as a collection of MediaItem DTOs.
     *
     * @return Collection<int, MediaItem>
     */
    protected function mediaItems(): Attribute
    {
        return Attribute::make(
            get: fn () => collect($this->media ?? [])->map(fn (array $item) => MediaItem::fromArray($item)),
        );
    }

    /**
     * The first image or video of the post, the one shown as its thumbnail.
     */
    public function coverMedia(): ?MediaItem
    {
        return $this->media_items->first(fn (MediaItem $item): bool => $item->isImage() || $item->isVideo());
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function approvalRequestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approval_requested_by');
    }

    /**
     * Who asked for approval: the member who sent the post for approval, or
     * its author for requests stored before that was recorded.
     */
    public function approvalRequester(): ?User
    {
        return $this->approval_requested_by !== null ? $this->approvalRequestedBy : $this->user;
    }

    public function ownedMedia(): HasMany
    {
        return $this->hasMany(Media::class, 'post_id')->orderBy('order');
    }

    public function walletTransactions(): MorphMany
    {
        return $this->morphMany(WalletTransaction::class, 'chargeable');
    }

    public function socialAccount(): BelongsTo
    {
        return $this->belongsTo(SocialAccount::class);
    }

    public function analyticsPublication(): HasOne
    {
        return $this->hasOne(AnalyticsPublication::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(PostNote::class);
    }

    /**
     * Posts created together with this one (one per destination), this post included.
     */
    public function groupPosts(): HasMany
    {
        return $this->hasMany(self::class, 'post_group_id', 'post_group_id');
    }

    public function labels(): BelongsToMany
    {
        return $this->belongsToMany(WorkspaceLabel::class);
    }

    public function scopeScheduled(Builder $query): Builder
    {
        return $query->where('status', PostStatus::Scheduled);
    }

    /**
     * Scheduled posts on the given channel, upcoming after `$after`.
     */
    public function scopeScheduledBetween(Builder $query, CarbonInterface $from, CarbonInterface $until): Builder
    {
        return $query->scheduled()->whereBetween('posts.scheduled_at', [$from, $until]);
    }

    public function scopePublishing(Builder $query): Builder
    {
        return $query->where('status', PostStatus::Publishing);
    }

    public function scopeWithLiveChannel(Builder $query): Builder
    {
        return $query->whereHas('socialAccount');
    }

    public function scopeScheduledOn(Builder $query, string $channelId, CarbonInterface $after): Builder
    {
        return $query->scheduled()
            ->where('scheduled_at', '>', $after)
            ->where('posts.social_account_id', $channelId);
    }

    /**
     * Posts holding their slot instant: scheduled posts and queue requests pending approval.
     */
    public function scopeHoldingSlot(Builder $query): Builder
    {
        return $query->where(fn (Builder $holding) => $holding->scheduled()
            ->orWhere(fn (Builder $pending) => $pending->pendingApproval()->where('schedule_mode', ScheduleMode::Queue)));
    }

    public function scopeOccupyingSlotsOn(Builder $query, string $channelId, CarbonInterface $after): Builder
    {
        return $query->holdingSlot()
            ->where('scheduled_at', '>', $after)
            ->where('posts.social_account_id', $channelId);
    }

    public function scopePendingQueueRequestsOn(Builder $query, string $channelId, CarbonInterface $after): Builder
    {
        return $query->pendingApproval()
            ->where('schedule_mode', ScheduleMode::Queue)
            ->where('scheduled_at', '>', $after)
            ->where('posts.social_account_id', $channelId);
    }

    public function scopeQueuedOn(Builder $query, string $channelId, CarbonInterface $after): Builder
    {
        return $query->scheduledOn($channelId, $after)->where('schedule_mode', ScheduleMode::Queue);
    }

    public function scopeDue(Builder $query): Builder
    {
        return $query->scheduled()->where('scheduled_at', '<=', now())->notHeldByBlock();
    }

    public function scopeLatestFailureFirst(Builder $query): Builder
    {
        return $query
            ->orderByRaw('posts.publication_updated_at is null')
            ->orderByDesc('posts.publication_updated_at')
            ->orderByDesc('posts.id');
    }

    public function scopeHeldByBlock(Builder $query): Builder
    {
        return $query->where(fn (Builder $held): Builder => $held
            ->whereHas('user', fn (Builder $author): Builder => $author->whereNotNull('blocked_at'))
            ->orWhereHas('workspace.account.owner', fn (Builder $owner): Builder => $owner->whereNotNull('blocked_at')));
    }

    public function scopeNotHeldByBlock(Builder $query): Builder
    {
        return $query->whereNot(fn (Builder $held): Builder => $held->heldByBlock());
    }

    public function scopeDraft(Builder $query): Builder
    {
        return $query->where('status', PostStatus::Draft);
    }

    public function scopePendingApproval(Builder $query): Builder
    {
        return $query->where('status', PostStatus::PendingApproval);
    }

    /**
     * Posts whose approval was asked by the user (see approvalRequester()).
     */
    public function scopeApprovalRequestedBy(Builder $query, User $user): Builder
    {
        return $query->where(fn (Builder $requested): Builder => $requested
            ->where('posts.approval_requested_by', $user->id)
            ->orWhere(fn (Builder $legacy): Builder => $legacy
                ->whereNull('posts.approval_requested_by')
                ->where('posts.user_id', $user->id)));
    }

    /**
     * Hides the pending posts a requester did not ask for; null (an approver) sees every one.
     */
    public function scopeVisiblePendingApprovalsFor(Builder $query, ?User $requester): Builder
    {
        return $query->when($requester !== null, fn (Builder $visible): Builder => $visible->where(fn (Builder $inner): Builder => $inner
            ->where('posts.status', '!=', PostStatus::PendingApproval)
            ->orWhere(fn (Builder $own): Builder => $own->approvalRequestedBy($requester))));
    }

    public function scopeLatestScheduledFirst(Builder $query): Builder
    {
        return $query->orderByRaw('CASE WHEN posts.scheduled_at IS NULL THEN 0 ELSE 1 END')
            ->orderByDesc('posts.scheduled_at')
            ->orderByDesc('posts.created_at')
            ->orderByDesc('posts.id');
    }

    public function scopeCreatedInTryPost(Builder $query): Builder
    {
        return $query->where('posts.origin', Origin::TryPost);
    }

    public function scopeImported(Builder $query): Builder
    {
        return $query->where('posts.origin', Origin::Network);
    }

    public function scopePublished(Builder $query): Builder
    {
        return $query->where('status', PostStatus::Published);
    }

    public function scopeFailed(Builder $query): Builder
    {
        return $query->where('status', PostStatus::Failed);
    }

    /**
     * Newest attempt first: when the post went out, else when it was due to go
     * out, else when it was written. Never updated_at, which any later write
     * (a release backfill, a label) moves without the post being sent again.
     */
    public function scopeLatestAttempt(Builder $query): Builder
    {
        return $query->orderByRaw('COALESCE(posts.published_at, posts.scheduled_at, posts.created_at) DESC');
    }

    /**
     * Approval requests by when they are due, requests without a time last,
     * then by when they were asked for.
     */
    public function scopeApprovalOrder(Builder $query): Builder
    {
        return $query->orderByRaw('posts.scheduled_at IS NULL')
            ->orderBy('posts.scheduled_at')
            ->orderBy('posts.approval_requested_at');
    }

    /**
     * How many posts of the query each channel has, keyed by channel id, in
     * one grouped count; a channel with none is absent.
     *
     * @param  Builder<Post>  $query
     * @return array<string, int>
     */
    public static function countPerChannel(Builder $query): array
    {
        return $query->toBase()
            ->select('posts.social_account_id')
            ->selectRaw('count(*) as aggregate')
            ->groupBy('posts.social_account_id')
            ->pluck('aggregate', 'social_account_id')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();
    }

    /**
     * Posts on any of the channels; no filter when $channelIds is null.
     *
     * @param  list<string>|null  $channelIds
     */
    public function scopeOnChannels(Builder $query, ?array $channelIds): Builder
    {
        return $query->when($channelIds !== null, fn (Builder $filtered): Builder => $filtered->whereIn('posts.social_account_id', $channelIds));
    }

    /**
     * Posts TryPost published to TikTok.
     */
    public function scopePublishedToTikTok(Builder $query): Builder
    {
        return $query->createdInTryPost()
            ->where('posts.platform', Platform::TikTok)
            ->publicationPublished();
    }

    public function scopeSentToXByTryPost(Builder $query): Builder
    {
        return $query->createdInTryPost()
            ->onPlatforms([Platform::X])
            ->wentOut();
    }

    /**
     * Posts the network confirmed as published.
     */
    public function scopePublicationPublished(Builder $query): Builder
    {
        return $query->where('posts.publish_status', PublishStatus::Published);
    }

    /**
     * Posts the network published, including those deleted there since: they
     * still count as published by the user (posting goal, lifecycle).
     */
    public function scopeWentOut(Builder $query): Builder
    {
        return $query->whereIn('posts.publish_status', PublishStatus::wentOutCases());
    }

    public function scopePublicationRefused(Builder $query): Builder
    {
        return $query->whereIn('posts.publish_status', PublishStatus::refusedCases());
    }

    public function scopePublicationIn(Builder $query, PublishStatus ...$statuses): Builder
    {
        return $query->whereIn('posts.publish_status', $statuses);
    }

    public function scopeSettledBetween(Builder $query, CarbonInterface $from, CarbonInterface $until): Builder
    {
        return $query->where(fn (Builder $settled): Builder => $settled
            ->where(fn (Builder $sent): Builder => $sent->wentOutBetween($from, $until))
            ->orWhere(fn (Builder $refused): Builder => $refused->publicationRefusedBetween($from, $until)));
    }

    /** A sent post counts at `published_at`: a later write on its publication must not make an old post count again. */
    public function scopeWentOutBetween(Builder $query, CarbonInterface $from, CarbonInterface $until): Builder
    {
        return $query->wentOut()->whereBetween('posts.published_at', [$from, $until]);
    }

    /** A refused post counts when the network refused it, its last publication write. */
    public function scopePublicationRefusedBetween(Builder $query, CarbonInterface $from, CarbonInterface $until): Builder
    {
        return $query->publicationRefused()->notFailedForDailyLimit()->whereBetween('posts.publication_updated_at', [$from, $until]);
    }

    /** A failed row is only a candidate here: whether it reached the network is read from its context. */
    public function scopeCountedTowardDailyLimit(Builder $query, CarbonInterface $from, CarbonInterface $until, CarbonInterface $inFlightSince): Builder
    {
        return $query->createdInTryPost()
            ->where(fn (Builder $counted): Builder => $counted
                ->where(fn (Builder $sent): Builder => $sent
                    ->publicationIn(PublishStatus::Published, PublishStatus::Deleted, PublishStatus::PendingReview, PublishStatus::Failed, PublishStatus::Rejected)
                    ->sentBetween($from, $until))
                ->orWhere(fn (Builder $inFlight): Builder => $inFlight
                    ->publicationIn(PublishStatus::Publishing)
                    ->where('posts.publication_updated_at', '>=', $inFlightSince))
                ->orWhere(fn (Builder $retrying): Builder => $retrying
                    ->publicationIn(PublishStatus::Retrying)
                    ->whereNotNull('posts.error_context->'.PublishCheckpoint::DAILY_LIMIT_PASSED)));
    }

    public function scopeSentBetween(Builder $query, CarbonInterface $from, CarbonInterface $until): Builder
    {
        return $query->where(fn (Builder $at): Builder => $at
            ->where(fn (Builder $submitted): Builder => $submitted
                ->where('posts.submitted_at', '>', $from)
                ->where('posts.submitted_at', '<=', $until))
            ->orWhere(fn (Builder $published): Builder => $published
                ->whereNull('posts.submitted_at')
                ->where('posts.published_at', '>', $from)
                ->where('posts.published_at', '<=', $until))
            ->orWhere(fn (Builder $written): Builder => $written
                ->whereNull('posts.submitted_at')
                ->whereNull('posts.published_at')
                ->where('posts.publication_updated_at', '>', $from)
                ->where('posts.publication_updated_at', '<=', $until)));
    }

    public function scopeNotFailedForDailyLimit(Builder $query): Builder
    {
        return $query->where(fn (Builder $post): Builder => $post
            ->whereNull('posts.error_context->category')
            ->orWhere('posts.error_context->category', '!=', ErrorCategory::DailyLimit->value));
    }

    public function scopeCreatedVia(Builder $query, CreatedVia ...$sources): Builder
    {
        return $query->whereIn('posts.created_via', $sources);
    }

    /**
     * Posts on any of the platforms; no filter when the list is empty.
     *
     * @param  list<Platform>  $platforms
     */
    public function scopeOnPlatforms(Builder $query, array $platforms): Builder
    {
        return $query->when(filled($platforms), fn (Builder $filtered): Builder => $filtered->whereIn('posts.platform', $platforms));
    }

    /**
     * Unknown also matches a category the enum does not know (Google Business
     * writes `review_unconfirmed`), as `ErrorCategory::fromValueOrUnknown()` reads it.
     */
    public function scopeInErrorCategory(Builder $query, ErrorCategory $category): Builder
    {
        if ($category !== ErrorCategory::Unknown) {
            return $query->where('posts.error_context->category', $category->value);
        }

        $known = collect(ErrorCategory::cases())
            ->reject(fn (ErrorCategory $case): bool => $case === ErrorCategory::Unknown)
            ->map(fn (ErrorCategory $case): string => $case->value)
            ->all();

        return $query->where(fn (Builder $unknown): Builder => $unknown
            ->whereNull('posts.error_context->category')
            ->orWhereNotIn('posts.error_context->category', $known));
    }

    public function scopeBlockedForBalanceBetween(Builder $query, CarbonInterface $from, CarbonInterface $until): Builder
    {
        return $query->failed()
            ->publicationIn(PublishStatus::Failed)
            ->inErrorCategory(ErrorCategory::InsufficientBalance)
            ->where('posts.publication_updated_at', '>=', $from)
            ->where('posts.publication_updated_at', '<', $until);
    }

    /**
     * @param  list<ErrorCategory>  $categories
     */
    public function scopeInAnyErrorCategory(Builder $query, array $categories): Builder
    {
        return $query->where(fn (Builder $any): Builder => collect($categories)->reduce(
            fn (Builder $matching, ErrorCategory $category): Builder => $matching->orWhere(fn (Builder $one): Builder => $one->inErrorCategory($category)),
            $any,
        ));
    }

    public function scopeCountPostsBy(Builder $query, string ...$columns): Builder
    {
        return $query->select($columns)->selectRaw('count(*) as total')->groupBy($columns);
    }

    public function scopeLastRefusalPerPlatform(Builder $query): Builder
    {
        return $query->publicationRefused()
            ->notFailedForDailyLimit()
            ->select('posts.platform')
            ->selectRaw('max(posts.publication_updated_at) as last_failure_at')
            ->groupBy('posts.platform');
    }

    public function scopeCountPostsByErrorCategory(Builder $query, string ...$columns): Builder
    {
        return $query->countPostsBy(...$columns)
            ->addSelect('posts.error_context->category as category')
            ->groupBy('posts.error_context->category');
    }

    /**
     * Posts a network refused for a limit whose next attempt is due.
     */
    public function scopeDueForLimitRetry(Builder $query): Builder
    {
        return $query->where('posts.publish_status', PublishStatus::Retrying)
            ->where('posts.retry_at', '<=', now())
            ->notHeldByBlock();
    }

    public function scopeIncludedInAnalytics(Builder $query): Builder
    {
        return $query->whereIn('posts.platform', Platform::analyticsValues());
    }

    /** Posts on the networks Insights does not read (LinkedIn, Google Business, Telegram, Discord). */
    public function scopeOutsideAnalytics(Builder $query): Builder
    {
        return $query->whereNotIn('posts.platform', Platform::analyticsValues());
    }

    /**
     * Posts carrying any of the labels, plus posts without labels when $untagged is set; no filter when both are empty.
     *
     * @param  list<string>  $labelIds
     */
    public function scopeMatchingLabelFilter(Builder $query, array $labelIds, bool $untagged = false): Builder
    {
        return $query->when($labelIds !== [] || $untagged, fn (Builder $filtered): Builder => $filtered->where(fn (Builder $inner): Builder => $inner
            ->when($labelIds !== [], fn (Builder $any): Builder => $any->whereHas('labels', fn (Builder $labels): Builder => $labels->whereIn('workspace_labels.id', $labelIds)))
            ->when($untagged, fn (Builder $none): Builder => $none->orWhereDoesntHave('labels'))));
    }

    public function scopeWithStatus(Builder $query, ?PostStatus $status): Builder
    {
        return $query->when($status, fn (Builder $filtered): Builder => $filtered->where('status', $status));
    }

    public function scopeContentContains(Builder $query, ?string $search): Builder
    {
        return $query->when(filled($search), fn (Builder $filtered): Builder => $filtered->whereLike('content', "%{$search}%"));
    }

    public function markAsPublishing(): void
    {
        $this->update(['status' => PostStatus::Publishing]);
    }

    public function markAsPublished(): void
    {
        $this->update([
            'status' => PostStatus::Published,
            'published_at' => $this->published_at ?? now(),
        ]);
    }

    public function markAsFailed(): void
    {
        $this->update(['status' => PostStatus::Failed]);
    }

    public function isHeldByBlock(): bool
    {
        return static::query()->whereKey($this->getKey())->heldByBlock()->exists();
    }

    /**
     * `isHeldByBlock()` from the author and owner already loaded, for a list
     * that eager-loads `user` and `workspace.account.owner`.
     */
    public function isHeldByLoadedBlock(): bool
    {
        if ($this->user?->isBlocked() === true) {
            return true;
        }

        return $this->workspace?->account?->owner?->isBlocked() === true;
    }

    public function waitForUnblock(): void
    {
        if ($this->publish_status === PublishStatus::Retrying) {
            $this->writePublication(['retry_at' => now()]);

            return;
        }

        if (PublishCheckpoint::passedDailyLimit($this->error_context)) {
            $this->writeErrorContext([], [PublishCheckpoint::DAILY_LIMIT_PASSED]);
        }

        $this->update([
            'status' => PostStatus::Scheduled,
            'scheduled_at' => $this->scheduled_at ?? now(),
        ]);
    }

    /**
     * The post has a destination: a channel, or the snapshot of one that was deleted.
     */
    public function hasDestination(): bool
    {
        return filled($this->platform);
    }

    /**
     * The post's channel still exists.
     */
    public function hasChannel(): bool
    {
        return filled($this->social_account_id);
    }

    /**
     * A TikTok post TryPost published to everyone that still carries the
     * Content Posting `publish_id`: TikTok reports the video id only after
     * moderation, and only for a post public to everyone.
     */
    public function awaitsTikTokVideoId(): bool
    {
        return $this->platform === Platform::TikTok
            && $this->origin === Origin::TryPost
            && $this->publish_status === PublishStatus::Published
            && filled($this->platform_post_id)
            && ! ctype_digit($this->platform_post_id)
            && PrivacyLevel::tryFrom((string) data_get($this->meta, 'privacy_level')) === PrivacyLevel::PublicToEveryone;
    }

    /**
     * Display name, falling back to the snapshot when the account was deleted.
     */
    protected function displayName(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->socialAccount?->accountDisplayName() ?? $this->platform_name ?? $this->platform?->label(),
        );
    }

    /**
     * Username, falling back to the snapshot when the account was deleted.
     */
    protected function displayUsername(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->socialAccount?->username ?? $this->platform_username,
        );
    }

    /**
     * Avatar URL, falling back to the snapshot when the account was deleted.
     */
    protected function displayAvatar(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->socialAccount?->avatar_url
                ?: ($this->platform_avatar ? Storage::url($this->platform_avatar) : null),
        );
    }

    /**
     * "Facebook Page (@handle)" for emails. Username first, then display name
     * (live account or the snapshot). When neither is set, just the platform
     * name, never "(@)". Empty for a draft without a channel.
     */
    public function notificationLabel(): string
    {
        if (blank($this->platform)) {
            return '';
        }

        $identifier = $this->display_username
            ?: $this->socialAccount?->display_name
            ?: $this->platform_name;

        if (! filled($identifier) || $identifier === $this->platform->label()) {
            return $this->platform->label();
        }

        return "{$this->platform->label()} (@{$identifier})";
    }

    /**
     * Whether the publisher attaches the link preview card for the first URL.
     * False only when the user dropped the card in the composer.
     */
    public function attachesLinkPreview(): bool
    {
        return data_get($this->meta, 'link_preview') !== false;
    }

    public function markPublicationPublishing(): void
    {
        $this->writePublication(['publish_status' => PublishStatus::Publishing, 'retry_at' => null]);
    }

    /**
     * The network refused the publish for a limit: the post waits, not
     * failed, until the scheduler picks it up at `retry_at`.
     *
     * @param  array<string, mixed>  $errorContext
     */
    public function markPublicationWaitingForLimitRetry(CarbonInterface $retryAt, string $errorMessage, array $errorContext): void
    {
        $this->writePublication([
            'publish_status' => PublishStatus::Retrying,
            'retry_at' => $retryAt,
            'error_message' => $errorMessage,
            'error_context' => $errorContext,
        ]);
    }

    public function sentReplyCount(): int
    {
        return collect($this->thread_reply_ids)->count();
    }

    /**
     * The network deleted the post after it was published.
     */
    public function isDeletedOnNetwork(): bool
    {
        return $this->status === PostStatus::Published
            && $this->publish_status === PublishStatus::Deleted;
    }

    public function failedForDailyLimit(): bool
    {
        if ($this->status !== PostStatus::Failed) {
            return false;
        }

        if (PublishCheckpoint::reachedNetwork($this->error_context)) {
            return false;
        }

        return ErrorCategory::tryFromContext($this->error_context) === ErrorCategory::DailyLimit;
    }

    public function canTakeQueueSlot(): bool
    {
        if ($this->failedForDailyLimit()) {
            return true;
        }

        if (blank($this->social_account_id)) {
            return false;
        }

        return self::query()->whereKey($this->getKey())->scheduledOn($this->social_account_id, now()->addMinute())->exists();
    }

    public function resetPublicationForReschedule(): void
    {
        $this->writePublication([
            'publish_status' => PublishStatus::Pending,
            'error_message' => null,
            'error_context' => PublishCheckpoint::keptForReschedule($this->error_context),
            'retry_at' => null,
        ]);
    }

    public function isPublicationWaitingForLimitRetry(): bool
    {
        return $this->publish_status === PublishStatus::Retrying && $this->retry_at?->isFuture() === true;
    }

    public function markPublicationPublished(string $platformPostId, ?string $platformUrl = null): void
    {
        $now = now();

        $this->writePublication([
            'publish_status' => PublishStatus::Published,
            'platform_post_id' => $platformPostId,
            'platform_url' => $platformUrl,
            'published_at' => $now,
            'retry_at' => null,
            'error_message' => null,
            'error_context' => null,
        ]);

        $this->socialAccount?->update(['last_used_at' => $now]);
    }

    /**
     * The provider accepted the post but has not finished reviewing it. It is
     * neither published nor failed until the review settles.
     */
    public function markPublicationPendingReview(string $platformPostId, ?string $platformUrl = null): void
    {
        $this->writePublication([
            'publish_status' => PublishStatus::PendingReview,
            'platform_post_id' => $platformPostId,
            'platform_url' => $platformUrl,
            'submitted_at' => $this->submitted_at ?? now(),
            'retry_at' => null,
            'error_message' => null,
            'error_context' => null,
        ]);
    }

    /**
     * The provider accepted the post and then refused it in review. Unlike a
     * failure, the remote row exists, so its id and URL are kept for support.
     *
     * @param  array<string, mixed>|null  $errorContext
     */
    public function markPublicationRejected(string $platformPostId, ?string $platformUrl, string $errorMessage, ?array $errorContext = null): void
    {
        $this->writePublication([
            'publish_status' => PublishStatus::Rejected,
            'platform_post_id' => $platformPostId,
            'platform_url' => $platformUrl,
            'retry_at' => null,
            'error_message' => $errorMessage,
            'error_context' => $errorContext,
        ]);
    }

    /**
     * The network no longer returns a post it published (deleted there). Its id and
     * URL are kept for support; only a published post moves.
     *
     * Written in a transaction so its webhook, sent after commit, reads the post
     * once `writePublication()` gave its timestamps back.
     */
    public function markPublicationDeleted(): void
    {
        if ($this->publish_status === PublishStatus::Published) {
            DB::transaction(fn () => $this->writePublication(['publish_status' => PublishStatus::Deleted]));
        }
    }

    /**
     * A post marked deleted that the network lists again was never gone. Written in
     * a transaction for the same reason as {@see self::markPublicationDeleted()}.
     */
    public function markPublicationRestored(): void
    {
        if ($this->publish_status === PublishStatus::Deleted) {
            DB::transaction(fn () => $this->writePublication(['publish_status' => PublishStatus::Published]));
        }
    }

    /**
     * @param  array<string, mixed>|null  $errorContext
     */
    public function markPublicationFailed(string $errorMessage, ?array $errorContext = null): void
    {
        $this->writePublication([
            'publish_status' => PublishStatus::Failed,
            'retry_at' => null,
            'error_message' => $errorMessage,
            'error_context' => $errorContext,
            'platform_post_id' => null,
            'platform_url' => null,
        ]);
    }

    /**
     * Writes the publication fields with their own clock, so a publish attempt
     * never moves `updated_at` and a label or note never moves the clock.
     *
     * @param  array<string, mixed>  $attributes
     */
    public function writePublication(array $attributes): void
    {
        static::withoutTimestamps(fn () => $this->forceFill([...$attributes, 'publication_updated_at' => now()])->save());
    }

    /**
     * @param  array<string, mixed>  $set
     * @param  list<string>  $forget
     */
    public function writeErrorContext(array $set, array $forget = []): void
    {
        $this->writePublication(['error_context' => [...Arr::except((array) $this->error_context, $forget), ...$set]]);
    }

    /**
     * Moves a post being published right now to the current time, remembering the
     * occurrence it consumed so a recurring series keeps its rhythm. Callers read
     * that occurrence before they overwrite scheduled_at.
     */
    public function moveScheduleToNow(?CarbonInterface $occurrence): void
    {
        $this->update([
            'scheduled_at' => now(),
            'recurrence_anchor_at' => $this->isRecurring()
                ? ($this->recurrence_anchor_at ?? $occurrence)
                : null,
        ]);
    }

    /**
     * The occurrence this post stands for in its series: the one publish-now
     * consumed, or its scheduled time.
     */
    public function currentOccurrence(): ?CarbonInterface
    {
        return $this->recurrence_anchor_at ?? $this->scheduled_at;
    }

    public function isRecurring(): bool
    {
        return $this->recurrence_frequency !== null && $this->recurrence_interval !== null;
    }

    /**
     * @return array{recurrence_interval: null, recurrence_frequency: null, recurrence_remaining: null, recurrence_anchor_at: null, recurrence_origin_at: null}
     */
    public static function withoutRecurrence(): array
    {
        return [
            'recurrence_interval' => null,
            'recurrence_frequency' => null,
            'recurrence_remaining' => null,
            'recurrence_anchor_at' => null,
            'recurrence_origin_at' => null,
        ];
    }

    /**
     * MediaTypes accepted by this post's channel. Without a channel, accept anything.
     *
     * @return array<Type>
     */
    public function allowedMediaTypes(): array
    {
        return self::allowedMediaTypesFor(collect([$this->socialAccount?->platform])->filter());
    }

    /**
     * Media types acceptable across a set of platforms (intersection; empty = all).
     *
     * @param  Collection<int, Platform>  $platforms
     * @return array<Type>
     */
    public static function allowedMediaTypesFor(Collection $platforms): array
    {
        if ($platforms->isEmpty()) {
            return Type::cases();
        }

        $sets = $platforms
            ->map(fn (Platform $platform) => array_map(fn ($type) => $type->value, $platform->allowedMediaTypes()))
            ->all();

        return array_map(
            Type::from(...),
            array_values(array_intersect(...$sets)),
        );
    }

    /**
     * Append items (by `id` or `upload_token`) after the post's current media,
     * under a row lock so concurrent writers don't overwrite each other's
     * appends. Every item ends as a row this post owns.
     *
     * @param  array<int, array<string, mixed>>  $items
     */
    public function appendMedia(array $items, ?MediaCopyBatch $batch = null): void
    {
        $append = function (MediaCopyBatch $batch) use ($items): void {
            $fresh = static::query()->whereKey($this->id)->lockForUpdate()->firstOrFail();

            SyncOwnedMedia::execute($fresh, [...($fresh->media ?? []), ...array_values($items)], $batch);

            $this->setRawAttributes($fresh->getAttributes(), true);
        };

        if ($batch !== null) {
            DB::transaction(fn () => $append($batch));

            return;
        }

        MediaCopyBatch::run($append);
    }
}
