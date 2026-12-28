<?php

declare(strict_types=1);

namespace App\Models;

use App\Actions\Analytics\DispatchAccountAnalytics;
use App\Actions\Analytics\MoveAnalyticsIdentity;
use App\Actions\Inbox\DispatchInboxBackfill;
use App\Actions\SocialAccount\ApplyChannelDefaults;
use App\Actions\SocialAccount\RealignChannelPosts;
use App\Casts\PostingScheduleCast;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Inbox\InboxTab;
use App\Enums\Notification\Type;
use App\Enums\SocialAccount\GatedFeature;
use App\Enums\SocialAccount\Platform as SocialPlatform;
use App\Enums\SocialAccount\Status;
use App\Exceptions\SocialAccount\NetworkAlreadyConnectedException;
use App\Features\Inbox;
use App\Jobs\SendNotification;
use App\Mail\AccountDisconnected;
use App\Models\Scopes\SocialAccountOrderScope;
use App\Observers\ComposerVersionObserver;
use App\Observers\SocialAccountObserver;
use App\Services\Inbox\InboxDrivers;
use App\Support\Analytics\YouTubeDataLifetime;
use App\Support\ChannelPermissions;
use App\Support\GoogleBusinessResourceName;
use App\Support\Social\BlueskyTokenScope;
use App\Support\Timezone;
use App\Support\Wallet\WalletBilling;
use Carbon\CarbonInterface;
use Database\Factories\SocialAccountFactory;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\ScopedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

#[ObservedBy([SocialAccountObserver::class, ComposerVersionObserver::class])]
#[ScopedBy(SocialAccountOrderScope::class)]
class SocialAccount extends Model
{
    /** @use HasFactory<SocialAccountFactory> */
    use HasFactory, HasUuids;

    /** A channel in one of these needs reconnecting. */
    public const array DISCONNECTED_STATUSES = [Status::Disconnected, Status::TokenExpired];

    public const int X_LONG_POST_LENGTH = 25000;

    /**
     * @var list<string>
     */
    public const array X_LONG_POST_SUBSCRIPTIONS = ['Basic', 'Premium', 'PremiumPlus'];

    /** The X verification types that show a badge: blue (paid), business (gold) and government (gray). */
    public const array X_VERIFIED_BADGES = ['blue', 'business', 'government'];

    /**
     * @var array<string, mixed>
     */
    protected $attributes = [
        'timezone' => Timezone::DEFAULT,
        'x_inbox_switch_version' => 0,
    ];

    protected $fillable = [
        'workspace_id',
        'platform',
        'platform_user_id',
        'username',
        'display_name',
        'avatar_url',
        'access_token',
        'refresh_token',
        'token_expires_at',
        'scopes',
        'meta',
        'status',
        'error_message',
        'disconnected_at',
        'last_used_at',
        'last_verified_at',
        'timezone',
        'posting_goal',
        'posting_schedule',
    ];

    protected $hidden = [
        'access_token',
        'refresh_token',
        'meta',
    ];

    protected $appends = [
        'display_label',
        'handle_label',
        'verified_badge',
    ];

    protected function casts(): array
    {
        return [
            'platform' => SocialPlatform::class,
            'status' => Status::class,
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'token_expires_at' => 'datetime',
            'disconnected_at' => 'datetime',
            'last_used_at' => 'datetime',
            'last_verified_at' => 'datetime',
            'stored_data_expires_at' => 'datetime',
            'x_analytics_enabled_at' => 'datetime',
            'x_inbox_enabled_at' => 'datetime',
            'x_inbox_switch_version' => 'integer',
            'scopes' => 'array',
            'meta' => 'array',
            'position' => 'integer',
            'posting_goal' => 'integer',
            'posting_schedule' => PostingScheduleCast::class,
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /**
     * Whether this X account may publish posts longer than 280 characters:
     * any paid subscription, or a verified organization.
     */
    public function hasXLongPosts(): bool
    {
        return $this->platform === SocialPlatform::X
            && (in_array(data_get($this->meta, 'x_subscription_type'), self::X_LONG_POST_SUBSCRIPTIONS, true)
                || data_get($this->meta, 'x_verified_type') === 'business');
    }

    /**
     * The hard character cap for this account's posts. Same as the platform's,
     * except an X account with long posts.
     */
    public function maxContentLength(): int
    {
        return $this->hasXLongPosts() ? self::X_LONG_POST_LENGTH : $this->platform->maxContentLength();
    }

    /**
     * Persist a freshly authorized identity.
     *
     * A reconnect only reuses its row when the provider returned the very same
     * identity. Authorizing a different account is refused instead of repointing
     * the card (and every post scheduled against it) at a stranger.
     *
     * @param  array<string, mixed>  $values
     */
    public static function connectIdentity(
        Workspace $workspace,
        SocialPlatform $platform,
        string $platformUserId,
        array $values,
        ?self $reconnect = null,
    ): self {
        // Two connections finishing at once for the same network must not interleave
        // a reconnect's update-and-realign transaction with a fresh insert.
        try {
            $account = Cache::lock("social_connect:{$workspace->id}:{$platform->network()}", 10)
                ->block(5, fn (): self => static::persistIdentity(
                    $workspace,
                    $platform,
                    $platformUserId,
                    $values,
                    $reconnect,
                ));

            YouTubeDataLifetime::connected($account);

            if ((! $account->wasRecentlyCreated || $reconnect?->id === $account->id)
                && ! $account->wasChanged('status')) {
                app(DispatchAccountAnalytics::class)->handle($account);
                app(DispatchInboxBackfill::class)->handle($account);
            }

            return $account;
        } catch (LockTimeoutException) {
            throw NetworkAlreadyConnectedException::connectInProgress($platform);
        }
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private static function persistIdentity(
        Workspace $workspace,
        SocialPlatform $platform,
        string $platformUserId,
        array $values,
        ?self $reconnect,
    ): self {
        $values['platform'] = $platform;
        $values['platform_user_id'] = $platformUserId;

        $identity = [
            'platform' => $platform->value,
            'platform_user_id' => $platformUserId,
        ];

        if (
            $reconnect?->workspace_id === $workspace->id
            && $reconnect->platform->network() === $platform->network()
        ) {
            if (! $reconnect->isIdentity($platform, $platformUserId, data_get($values, 'meta.ig_user_id'))) {
                throw NetworkAlreadyConnectedException::identityMismatch($platform);
            }

            $previousPlatform = $reconnect->platform;
            $previousPlatformUserId = (string) $reconnect->platform_user_id;

            try {
                // The card and the targets that still have to publish through it
                // move together or not at all.
                DB::transaction(function () use ($reconnect, $values, $previousPlatform, $previousPlatformUserId, $platform): void {
                    $reconnect->update($values);

                    RealignChannelPosts::execute($reconnect, $previousPlatform, $platform);

                    if ($previousPlatform !== $platform) {
                        app(MoveAnalyticsIdentity::class)->handle($reconnect, $previousPlatformUserId);
                    }
                });
            } catch (UniqueConstraintViolationException) {
                throw new NetworkAlreadyConnectedException($platform);
            }

            return $reconnect;
        }

        try {
            $account = $workspace->socialAccounts()->updateOrCreate($identity, $values);
        } catch (UniqueConstraintViolationException) {
            $account = $workspace->socialAccounts()->where($identity)->firstOrFail();
            $account->update($values);

            return $account;
        }

        if ($account->wasRecentlyCreated) {
            static::applyChannelDefaults($account, $workspace);
        }

        return $account;
    }

    /**
     * Whether an identity a provider returned is this account: the same
     * platform user id, or, across the two Instagram platforms, the same
     * Instagram professional account id, since Instagram Login reports an
     * app-scoped id where Facebook reports the account id.
     */
    public function isAuthor(string $authorId): bool
    {
        return filled($authorId) && $authorId === (string) $this->platform_user_id;
    }

    public function isIdentity(SocialPlatform $platform, string $platformUserId, mixed $instagramUserId = null): bool
    {
        if ((string) $this->platform_user_id === $platformUserId) {
            return true;
        }

        if ($platform === $this->platform) {
            return false;
        }

        $identityAccountId = match ($platform) {
            SocialPlatform::InstagramFacebook => $platformUserId,
            SocialPlatform::Instagram => filled($instagramUserId) ? (string) $instagramUserId : null,
            default => null,
        };

        return filled($identityAccountId) && $identityAccountId === $this->instagramAccountId();
    }

    /**
     * The Instagram professional account id: the platform user id when
     * connected through Facebook, `meta.ig_user_id` when connected through
     * Instagram Login (stored on connect, and filled in for older accounts by
     * the daily connection check).
     */
    public function instagramAccountId(): ?string
    {
        return match ($this->platform) {
            SocialPlatform::InstagramFacebook => (string) $this->platform_user_id,
            SocialPlatform::Instagram => transform(data_get($this->meta, 'ig_user_id'), fn (mixed $id): string => (string) $id),
            default => null,
        };
    }

    /**
     * A new channel starts in its connector's time zone (the workspace owner's
     * when connected by webhook, UTC as a last resort) with a three-a-week goal
     * and the network's recommended slots, so it has a usable schedule even if
     * the post-connect goal dialog is dismissed.
     */
    private static function applyChannelDefaults(self $account, Workspace $workspace): void
    {
        ApplyChannelDefaults::execute($account, auth()->user()?->timezone ?? $workspace->owner?->timezone);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    public function analyticsSyncStates(): HasMany
    {
        return $this->hasMany(AnalyticsSyncState::class);
    }

    protected function isTokenExpired(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->token_expires_at && $this->token_expires_at->isPast(),
        );
    }

    protected function isTokenExpiringSoon(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->token_expires_at && $this->token_expires_at->isBefore(now()->addMinutes(15)),
        );
    }

    /**
     * Whether the token should be refreshed before use. Rotating-refresh-token
     * platforms are only refreshed once actually expired, to avoid rotating a
     * still-valid single-use refresh_token; extension-model platforms
     * (Instagram/Threads) must be refreshed while still valid because their
     * token can't be extended once expired.
     */
    public function needsProactiveTokenRefresh(): bool
    {
        return $this->is_token_expired
            || ($this->platform->extendsAccessTokenOnRefresh() && $this->is_token_expiring_soon);
    }

    /**
     * The stored zone read as its canonical identifier, so an alias the tz
     * database renamed after it was saved never reaches Carbon.
     */
    protected function timezone(): Attribute
    {
        return Attribute::make(
            get: fn (string $value): string => Timezone::usable($value),
        );
    }

    protected function avatarUrl(): Attribute
    {
        return Attribute::make(
            get: fn (?string $value) => $value ? Storage::url($value) : null,
        );
    }

    protected function profileUrl(): Attribute
    {
        return Attribute::make(
            get: function (): ?string {
                $username = $this->username;
                $platformUserId = $this->platform_user_id;

                return match ($this->platform) {
                    SocialPlatform::Facebook => ($username || $platformUserId)
                        ? 'https://facebook.com/'.($username ?: $platformUserId)
                        : null,
                    SocialPlatform::LinkedIn => $username ? "https://linkedin.com/in/{$username}" : null,
                    SocialPlatform::LinkedInPage => $username ? "https://linkedin.com/company/{$username}" : null,
                    SocialPlatform::X => $username ? "https://x.com/{$username}" : null,
                    SocialPlatform::TikTok => $username ? "https://tiktok.com/@{$username}" : null,
                    SocialPlatform::Instagram, SocialPlatform::InstagramFacebook => $username
                        ? "https://instagram.com/{$username}"
                        : null,
                    SocialPlatform::YouTube => $username ? "https://youtube.com/@{$username}" : null,
                    SocialPlatform::Threads => $username ? "https://threads.net/@{$username}" : null,
                    SocialPlatform::Bluesky => $username ? "https://bsky.app/profile/{$username}" : null,
                    SocialPlatform::Pinterest => $username ? "https://pinterest.com/{$username}" : null,
                    SocialPlatform::Mastodon => ($username && data_get($this->meta, 'instance'))
                        ? rtrim((string) data_get($this->meta, 'instance'), '/')."/@{$username}"
                        : null,
                    SocialPlatform::Telegram => $username ? "https://t.me/{$username}" : null,
                    SocialPlatform::GoogleBusiness => filled(data_get($this->meta, 'maps_uri'))
                        ? (string) data_get($this->meta, 'maps_uri')
                        : (filled(data_get($this->meta, 'location_id'))
                            ? GoogleBusinessResourceName::dashboardUrl((string) data_get($this->meta, 'location_id'))
                            : null),
                    default => null,
                };
            },
        );
    }

    /**
     * Friendly label for email templates — the display name wins over the
     * username when both are set.
     */
    public function accountDisplayName(): string
    {
        return $this->display_name ?: $this->username ?: $this->platform->label();
    }

    /**
     * The channel identity a new post keeps, so the post still shows
     * who it went to after the account is renamed or disconnected.
     *
     * @return array{platform_name: string, platform_username: ?string, platform_avatar: ?string}
     */
    public function channelSnapshot(): array
    {
        return [
            'platform_name' => $this->accountDisplayName(),
            'platform_username' => $this->username,
            'platform_avatar' => $this->getRawOriginal('avatar_url'),
        ];
    }

    /**
     * The Bluesky server (PDS) this account signed in through.
     */
    protected function blueskyService(): Attribute
    {
        return Attribute::get(fn (): string => data_get($this->meta, 'service') ?? config('trypost.platforms.bluesky.default_service'));
    }

    /**
     * The Mastodon instance this account lives on.
     */
    protected function mastodonInstance(): Attribute
    {
        return Attribute::get(fn (): string => data_get($this->meta, 'instance') ?? config('trypost.platforms.mastodon.default_instance'));
    }

    /**
     * Whether the token may read the account's statuses, private ones
     * included; without it only public statuses are readable, unauthenticated.
     */
    public function canReadMastodonStatuses(): bool
    {
        if ($this->platform !== SocialPlatform::Mastodon || blank($this->scopes)) {
            return false;
        }

        return ChannelPermissions::permits($this, GatedFeature::PrivatePostRead);
    }

    /**
     * Frontend-facing mirror of accountDisplayName() — appended to JSON so
     * Vue components stop re-implementing this fallback.
     */
    protected function displayLabel(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->accountDisplayName(),
        );
    }

    /**
     * Account handle without the "@" prefix — the more specific identifier
     * (username) wins over the friendlier display name when both are set.
     * Templates that render their own "@" (e.g. platform previews) use this.
     * Connectors normally populate at least one of username/display_name
     * (TikTok Login Kit still returns display_name via user.info.basic;
     * username needs user.info.profile, which self-hosters may trim).
     * The platform label is a last-resort fallback, not an expected path.
     */
    /**
     * The verification badge the network shows next to this account, or null.
     * Only X reports one today (`x_verified_type`, kept by SyncXSubscription).
     */
    protected function verifiedBadge(): Attribute
    {
        return Attribute::make(
            get: fn (): ?string => $this->platform === SocialPlatform::X
                && in_array(data_get($this->meta, 'x_verified_type'), self::X_VERIFIED_BADGES, true)
                    ? data_get($this->meta, 'x_verified_type')
                    : null,
        );
    }

    protected function handleLabel(): Attribute
    {
        return Attribute::make(
            get: fn () => $this->username ?: $this->display_name ?: $this->platform->label(),
        );
    }

    public function markAsDisconnected(string $errorMessage): void
    {
        $lock = Cache::lock("social_account_status:{$this->id}", 10);

        if ($lock->get()) {
            try {
                $this->refresh();
                $wasConnected = $this->status !== Status::Disconnected;

                $this->update([
                    'status' => Status::Disconnected,
                    'error_message' => $errorMessage,
                    'disconnected_at' => now(),
                ]);

                if ($wasConnected && $this->workspace->owner) {
                    SendNotification::dispatch(
                        user: $this->workspace->owner,
                        type: Type::AccountDisconnected,
                        mailable: new AccountDisconnected($this),
                    );
                }
            } finally {
                $lock->release();
            }
        }
    }

    public function markAsTokenExpired(string $errorMessage, bool $notify = true): void
    {
        $lock = Cache::lock("social_account_status:{$this->id}", 10);

        if (! $lock->get()) {
            return;
        }

        try {
            $this->refresh();
            $wasUsable = $this->status === Status::Connected;

            $this->update([
                'status' => Status::TokenExpired,
                'error_message' => $errorMessage,
                'disconnected_at' => $this->disconnected_at ?? now(),
            ]);

            if ($notify && $wasUsable && $this->workspace->owner) {
                SendNotification::dispatch(
                    user: $this->workspace->owner,
                    type: Type::AccountDisconnected,
                    mailable: new AccountDisconnected($this),
                );
            }
        } finally {
            $lock->release();
        }
    }

    public function markAsConnected(): void
    {
        $this->update([
            'status' => Status::Connected,
            'error_message' => null,
            'disconnected_at' => null,
        ]);
    }

    public function hasPostingSchedule(): bool
    {
        return ($this->posting_schedule?->nextSlots(now(), $this->timezone, 1) ?? []) !== [];
    }

    public function isDisconnected(): bool
    {
        return collect(self::DISCONNECTED_STATUSES)->contains($this->status);
    }

    public function scopeConnected(Builder $query): Builder
    {
        return $query->where('status', Status::Connected);
    }

    public function scopeYouTubeDataExpiredAt(Builder $query, CarbonInterface $moment): Builder
    {
        return $query->where('platform', SocialPlatform::YouTube)->where('stored_data_expires_at', '<=', $moment);
    }

    public function scopeDisconnected(Builder $query): Builder
    {
        return $query->whereIn('social_accounts.status', self::DISCONNECTED_STATUSES);
    }

    public function scopeCountChannelsBy(Builder $query, string ...$columns): Builder
    {
        return $query->select($columns)->selectRaw('count(*) as total')->groupBy($columns);
    }

    public function scopeWithFirstConnectedAt(Builder $query): Builder
    {
        return $query->selectRaw('min(social_accounts.created_at) as first_connected_at');
    }

    public function scopeIncludedInAnalytics(Builder $query): Builder
    {
        return $query->whereIn('platform', SocialPlatform::analyticsValues());
    }

    public function scopeOnInboxNetworks(Builder $query): Builder
    {
        return $query->whereIn('platform', app(InboxDrivers::class)->networkValues());
    }

    public function inboxSyncStates(): HasMany
    {
        return $this->hasMany(InboxSyncState::class);
    }

    public function inboxConversations(): HasMany
    {
        return $this->hasMany(InboxConversation::class);
    }

    public function authorName(): ?string
    {
        if (filled($this->display_name)) {
            return $this->display_name;
        }

        return $this->username;
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeFacebookPage(Builder $query, string $pageId): Builder
    {
        return $query->identityOn(SocialPlatform::Facebook, $pageId);
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeIdentityOn(Builder $query, SocialPlatform $platform, string $platformUserId): Builder
    {
        return $query->where('platform', $platform)->where('platform_user_id', $platformUserId);
    }

    /**
     * One Instagram account under either connection method: through a
     * Facebook Page its id is the channel's, through Instagram Login it is
     * kept in the meta.
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeInstagramIdentity(Builder $query, string $instagramId): Builder
    {
        return $query->where(fn (Builder $identity) => $identity
            ->where(fn (Builder $viaFacebook) => $viaFacebook->identityOn(SocialPlatform::InstagramFacebook, $instagramId))
            ->orWhere(fn (Builder $direct) => $direct->where('platform', SocialPlatform::Instagram)->where('meta->ig_user_id', $instagramId)));
    }

    /**
     * Whether the inbox reads this channel now: connected, its network's
     * inbox on, its grant enough and its account allowed the Inbox.
     */
    public function syncsInbox(): bool
    {
        if ($this->status !== Status::Connected || ! app(InboxDrivers::class)->isEnabled($this->platform)) {
            return false;
        }

        if (! $this->hasInboxCommentAccess()) {
            return false;
        }

        return $this->accountHasInbox();
    }

    public function accountHasInbox(): bool
    {
        return $this->workspace->account->features()->active(Inbox::class);
    }

    public function hasInboxCommentAccess(): bool
    {
        if (! app(InboxDrivers::class)->supportsPlatform($this->platform)) {
            return false;
        }

        if ($this->platform === SocialPlatform::Bluesky) {
            return true;
        }

        return filled($this->scopes)
            && ChannelPermissions::grants($this, ChannelPermissions::inboxScopes($this->platform, InboxTab::Comments));
    }

    public function hasInboxAccessFor(ConversationKind $kind): bool
    {
        return match ($kind) {
            ConversationKind::Comment, ConversationKind::Review => $this->hasInboxCommentAccess(),
            ConversationKind::Mention => $this->hasInboxMentionAccess(),
            ConversationKind::DirectMessage => $this->hasInboxDirectMessageAccess(),
        };
    }

    public function acceptsDirectMessages(): bool
    {
        if ($this->status !== Status::Connected) {
            return false;
        }

        if (! app(InboxDrivers::class)->readsKind($this->platform, ConversationKind::DirectMessage)) {
            return false;
        }

        return $this->hasInboxAccessFor(ConversationKind::DirectMessage);
    }

    public function hasInboxMentionAccess(): bool
    {
        return $this->hasInboxCommentAccess()
            && ChannelPermissions::grants($this, ChannelPermissions::inboxScopes($this->platform, InboxTab::Mentions));
    }

    private function hasInboxDirectMessageAccess(): bool
    {
        if (! $this->hasInboxCommentAccess()) {
            return false;
        }

        if ($this->platform === SocialPlatform::Bluesky) {
            return BlueskyTokenScope::allowsDirectMessages($this->access_token);
        }

        $scopes = ChannelPermissions::inboxScopes($this->platform, InboxTab::Messages);

        return filled($scopes) && ChannelPermissions::grants($this, $scopes);
    }

    /**
     * YouTube's API policy lets a token be used only for an active user.
     */
    public function isUsableByItsAccount(): bool
    {
        if ($this->platform !== SocialPlatform::YouTube) {
            return true;
        }

        return $this->workspace->account->hasAppAccess();
    }

    public function scopeCollectingAnalytics(Builder $query): Builder
    {
        return $query->connected()->analyticsEnabled();
    }

    public function billsXReads(): bool
    {
        if ($this->platform !== SocialPlatform::X) {
            return false;
        }

        return WalletBilling::isEnabled();
    }

    public function isAnalyticsEnabled(): bool
    {
        if (! $this->billsXReads()) {
            return true;
        }

        return filled($this->x_analytics_enabled_at);
    }

    public function isInboxEnabled(): bool
    {
        if (! $this->billsXReads()) {
            return true;
        }

        return filled($this->x_inbox_enabled_at);
    }

    public function isXInboxStillEnabled(): bool
    {
        if (! $this->isInboxEnabled()) {
            return false;
        }

        if (! $this->billsXReads()) {
            return true;
        }

        return static::query()
            ->whereKey($this->getKey())
            ->whereNotNull('x_inbox_enabled_at')
            ->where('x_inbox_switch_version', $this->x_inbox_switch_version)
            ->exists();
    }

    public function firstAnalyticsReadSince(): ?CarbonInterface
    {
        if (! $this->billsXReads()) {
            return null;
        }

        return $this->x_analytics_enabled_at;
    }

    public function scopeAnalyticsEnabled(Builder $query): Builder
    {
        if (! WalletBilling::isEnabled()) {
            return $query;
        }

        return $query->where(fn (Builder $allowed): Builder => $allowed
            ->where('platform', '!=', SocialPlatform::X)
            ->orWhereNotNull('x_analytics_enabled_at'));
    }
}
