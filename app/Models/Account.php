<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Account\LifecycleStage;
use App\Enums\Billing\ChannelAllowance;
use App\Models\Traits\BillsOwnerAsStripeCustomer;
use App\Models\Traits\HasUsage;
use App\Observers\AccountObserver;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Database\Factories\AccountFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Cashier\Cashier;

#[ObservedBy([AccountObserver::class])]
class Account extends Model
{
    /** @use HasFactory<AccountFactory> */
    use BillsOwnerAsStripeCustomer, HasFactory, HasUsage, HasUuids;

    public const SUBSCRIPTION_NAME = 'default';

    public static function postsCountCacheKey(string $accountId): string
    {
        return "account:{$accountId}:posts_count";
    }

    protected $fillable = [
        'owner_id',
        'name',
        'plan_id',
        'trial_ends_at',
    ];

    protected $casts = [
        'trial_ends_at' => 'datetime',
        'onboarding_completed_at' => 'datetime',
        'onboarding_dismissed_at' => 'datetime',
        'onboarding_skipped_steps' => 'array',
        'lifecycle_stage' => LifecycleStage::class,
        'lifecycle_stage_changed_at' => 'datetime',
        'activated_at' => 'datetime',
        'first_paid_at' => 'datetime',
    ];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function wallet(): HasOne
    {
        return $this->hasOne(Wallet::class)->chaperone('account');
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Cashier::$subscriptionModel, $this->getForeignKey())
            ->orderBy('created_at', 'desc')
            ->chaperone('owner');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function workspaces(): HasMany
    {
        return $this->hasMany(Workspace::class);
    }

    public function invites(): HasMany
    {
        return $this->hasMany(Invite::class);
    }

    public function offers(): BelongsToMany
    {
        return $this->belongsToMany(Offer::class)->withPivot('claimed_at', 'redeemed_at');
    }

    /**
     * The offers this account used: a checkout with them became active or
     * trialing, or their trial without a card started.
     */
    public function redeemedOffers(): BelongsToMany
    {
        return $this->offers()->wherePivotNotNull('redeemed_at');
    }

    /**
     * The offer a checkout uses: the most recently claimed one the account may
     * still use. Without one it pays the full price. Subscribing from billing
     * leaves trials out, since it charges at once.
     */
    public function currentOffer(bool $withTrial = true): ?Offer
    {
        return $this->offers()
            ->availableTo($this)
            ->unless($withTrial, fn (Builder $query): Builder => $query->withoutTrial())
            ->orderByPivot('claimed_at', 'desc')
            ->first();
    }

    /**
     * Reads the account again under a row lock, which lasts until the
     * transaction around it commits; null when the row is gone.
     */
    public function lock(): ?static
    {
        return $this->newQuery()->lockForUpdate()->find($this->getKey());
    }

    public function posts(): HasManyThrough
    {
        return $this->hasManyThrough(Post::class, Workspace::class);
    }

    public function socialAccounts(): HasManyThrough
    {
        return $this->hasManyThrough(SocialAccount::class, Workspace::class);
    }

    /**
     * The query twin of `hasAppAccess()`, wide on purpose: a live subscription
     * of any status or a generic trial; `hasAppAccess()` decides per account.
     */
    public function scopeSubscribedOrOnTrial(Builder $query): Builder
    {
        if (config('trypost.self_hosted')) {
            return $query;
        }

        return $query->where(fn (Builder $access): Builder => $access
            ->whereHas('subscriptions', fn (Builder $subscriptions): Builder => $subscriptions->live())
            ->orWhere('accounts.trial_ends_at', '>', now()));
    }

    /**
     * The query twin of `mustReviewChannels()`: a legacy plan with more
     * channels than it includes. The builder cannot compare a relation count
     * to a column of another table, hence the one raw subquery.
     */
    public function scopeAboveLegacyChannelCap(Builder $query): Builder
    {
        return $query
            ->whereHas('plan', fn (Builder $plan): Builder => $plan->where('bills_extra_channels', false))
            ->has('socialAccounts', '>', DB::raw('(select included_channels from plans where plans.id = accounts.plan_id)'));
    }

    /**
     * The aggregates the lifecycle stage is resolved from: whether any channel
     * exists, whatever its status, and the first and last posts TryPost published.
     */
    public function scopeWithLifecycleActivity(Builder $query): Builder
    {
        $publishedByTryPost = fn (Builder $posts): Builder => $posts->createdInTryPost()->wentOut();

        return $query
            ->withExists('socialAccounts as has_social_account')
            ->withMin(['posts as first_published_at' => $publishedByTryPost], 'published_at')
            ->withMax(['posts as last_published_at' => $publishedByTryPost], 'published_at')
            ->withCasts([
                'has_social_account' => 'boolean',
                'first_published_at' => 'datetime',
                'last_published_at' => 'datetime',
            ]);
    }

    /**
     * A subscription created at that moment falls inside a trial without a
     * card the account redeemed from an offer, whenever its webhook arrives.
     */
    public function subscribedDuringTrialWithoutCard(CarbonInterface $subscribedAt): bool
    {
        return $this->redeemedOffers()
            ->where('offers.requires_card', false)
            ->get()
            ->contains(fn (Offer $offer): bool => $subscribedAt->lessThan(Carbon::parse($offer->pivot->redeemed_at)->addDays($offer->trial_days)));
    }

    /**
     * Never billed and never redeemed an offer: a no-card trial is a redeemed
     * offer, so it counts as the first subscription and trials do not stack.
     * Cashier clears `trial_ends_at` on any new subscription, so the
     * redemption is the record that lasts.
     */
    public function isFirstTimeSubscriber(): bool
    {
        return ! $this->hasHadBillableSubscription() && $this->redeemedOffers()->doesntExist();
    }

    public function hasHadBillableSubscription(): bool
    {
        return $this->subscriptions->contains(fn (Subscription $subscription): bool => $subscription->becameBillable());
    }

    /**
     * Charged at least once. Cashier clears `trial_ends_at` when a subscription
     * is deleted, so a trial cancelled before its first charge cannot be told
     * apart from a paid one afterwards; `first_paid_at` keeps that fact.
     */
    public function hasPaidSubscription(): bool
    {
        return filled($this->first_paid_at);
    }

    public function hasActiveSubscription(): bool
    {
        if (config('trypost.self_hosted')) {
            return true;
        }

        return $this->subscribed(self::SUBSCRIPTION_NAME);
    }

    public function subscriptionStatus(): string
    {
        $subscription = $this->subscription(self::SUBSCRIPTION_NAME);

        if (! $subscription) {
            return 'none';
        }

        return $subscription->canceled() ? 'canceled' : $subscription->stripe_status;
    }

    /**
     * The plan holds the price of the current subscription: what a billing
     * checkout waits for, so Processing never returns to billing on the
     * plan the account had before.
     */
    public function planMatchesSubscription(): bool
    {
        $subscription = $this->validSubscription();

        return filled($subscription)
            && Plan::forStripePrices([$subscription->stripe_price])->whereKey($this->plan_id)->exists();
    }

    /**
     * The subscription while it still gives access (what `subscribed()`
     * checks): active, trialing or in its grace period.
     */
    public function validSubscription(): ?Subscription
    {
        $subscription = $this->subscription(self::SUBSCRIPTION_NAME);

        return $subscription?->valid() ? $subscription : null;
    }

    public function payingSubscription(): ?Subscription
    {
        return $this->subscriptions->first(fn (Subscription $subscription): bool => $subscription->isPaying());
    }

    public function hasAppAccess(): bool
    {
        if (config('trypost.self_hosted')) {
            return true;
        }

        return $this->subscribed(self::SUBSCRIPTION_NAME) || $this->onGenericTrial();
    }

    public function workspaceLimit(): ?int
    {
        if (config('trypost.self_hosted')) {
            return null;
        }

        if ($this->plan === null) {
            return 1;
        }

        return $this->plan->workspace_limit;
    }

    public function canCreateWorkspace(): bool
    {
        if (config('trypost.self_hosted')) {
            return true;
        }

        $limit = $this->workspaceLimit();

        if ($limit === null) {
            return true;
        }

        return $this->workspaces()->count() < $limit;
    }

    public function billableChannelCount(): int
    {
        return $this->socialAccounts()->count();
    }

    public function includedChannels(): int
    {
        return $this->plan?->included_channels ?? Plan::perChannel()->included_channels;
    }

    public function channelAllowance(int $adding): ChannelAllowance
    {
        if (config('trypost.self_hosted')) {
            return ChannelAllowance::Unlimited;
        }

        $channels = $this->billableChannelCount() + $adding;

        if ($adding <= 0 || $channels <= $this->includedChannels()) {
            return ChannelAllowance::Free;
        }

        $subscription = $this->validSubscription();

        if (blank($subscription)) {
            return ChannelAllowance::Subscribe;
        }

        if (! $this->plan?->bills_extra_channels) {
            return ChannelAllowance::MovePlan;
        }

        if ($channels <= $subscription->quantity) {
            return ChannelAllowance::Free;
        }

        return ChannelAllowance::Charge;
    }

    /**
     * @return Collection<int, string>
     */
    public function channelsWithinPlan(): Collection
    {
        return $this->socialAccounts()
            ->reorder()
            ->oldest('social_accounts.created_at')
            ->oldest('social_accounts.id')
            ->limit($this->includedChannels())
            ->pluck('social_accounts.id');
    }

    public function mustReviewChannels(): bool
    {
        if (config('trypost.self_hosted')) {
            return false;
        }

        if (blank($this->plan) || $this->plan->bills_extra_channels) {
            return false;
        }

        if (blank($this->validSubscription())) {
            return false;
        }

        return $this->billableChannelCount() > $this->includedChannels();
    }

    public function isPastDue(): bool
    {
        if (config('trypost.self_hosted')) {
            return false;
        }

        return (bool) $this->subscription(self::SUBSCRIPTION_NAME)?->pastDue();
    }

    public function isOnTrial(): bool
    {
        return $this->onGenericTrial() || (bool) $this->subscription(self::SUBSCRIPTION_NAME)?->onTrial();
    }

    public function activeTrialEndsAt(): ?CarbonInterface
    {
        $subscription = $this->subscription(self::SUBSCRIPTION_NAME);

        if ($subscription?->onTrial()) {
            return $subscription->trial_ends_at;
        }

        return $this->onGenericTrial() ? $this->trial_ends_at : null;
    }
}
