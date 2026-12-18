<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Admin\Offer\OfferState;
use Database\Factories\OfferFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Offer extends Model
{
    /** Copy every offer needs in `lang/<locale>/offers.php`. */
    public const array CHECKOUT_COPY = ['price', 'period', 'checkout_button'];

    /** Copy an offer that shows its banner needs too. */
    public const array BANNER_COPY = ['name', 'headline'];

    /** @use HasFactory<OfferFactory> */
    use HasFactory, HasUuids;

    protected $fillable = [
        'slug',
        'stripe_coupon_id',
        'trial_days',
        'allow_promotion_codes',
        'requires_card',
        'starts_at',
        'ends_at',
        'max_redemptions',
        'first_subscription_only',
        'show_banner',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'trial_days' => 'integer',
            'allow_promotion_codes' => 'boolean',
            'requires_card' => 'boolean',
            'max_redemptions' => 'integer',
            'first_subscription_only' => 'boolean',
            'show_banner' => 'boolean',
            'is_default' => 'boolean',
        ];
    }

    /**
     * Stored as true or null: the unique index allows many NULLs on both
     * engines, so the database itself keeps a single default offer.
     */
    protected function isDefault(): Attribute
    {
        return Attribute::make(
            get: fn (?bool $value): bool => (bool) $value,
            set: fn (bool $value): ?bool => $value ?: null,
        );
    }

    public function accounts(): BelongsToMany
    {
        return $this->belongsToMany(Account::class)->withPivot('claimed_at', 'redeemed_at');
    }

    /**
     * The accounts that redeemed the offer. Each one uses up a place.
     */
    public function redemptions(): BelongsToMany
    {
        return $this->accounts()->wherePivotNotNull('redeemed_at');
    }

    /**
     * Started, not ended, and with a place left. Only redemptions use up a
     * place; a claim alone never does.
     */
    public function scopeAvailable(Builder $query): Builder
    {
        return $query
            ->whereNowOrPast('offers.starts_at')
            ->where(fn (Builder $query): Builder => $query->whereNull('offers.ends_at')->orWhereFuture('offers.ends_at'))
            ->where(fn (Builder $query): Builder => $query->whereNull('offers.max_redemptions')->orHas('redemptions', '<', DB::raw('offers.max_redemptions')));
    }

    public function scopeDefault(Builder $query): Builder
    {
        return $query->where('offers.is_default', true);
    }

    /**
     * Claims keep whole seconds, so a link claimed in the same second as the
     * default, waiting on the account lock behind it, ties with it: the default
     * goes last. NULLs sort at opposite ends on PostgreSQL and MySQL, hence the
     * CASE.
     */
    public function scopeDefaultLast(Builder $query): Builder
    {
        return $query->orderByRaw('case when offers.is_default is null then 0 else 1 end');
    }

    /**
     * Available offers the account may still use: never one it redeemed, and
     * a first-subscription offer only while it has never subscribed or
     * started a trial.
     */
    public function scopeAvailableTo(Builder $query, Account $account): Builder
    {
        return $query
            ->available()
            ->whereDoesntHave('redemptions', fn (Builder $query): Builder => $query->whereKey($account->id))
            ->when(! $account->isFirstTimeSubscriber(), fn (Builder $query): Builder => $query->where('offers.first_subscription_only', false));
    }

    /**
     * A trial that needs no card starts in the app (Cashier's generic trial)
     * instead of at Stripe Checkout.
     */
    public function startsWithoutCard(): bool
    {
        return ! $this->requires_card && $this->hasTrial();
    }

    public function hasTrial(): bool
    {
        return $this->trial_days > 0;
    }

    public function state(): OfferState
    {
        if (filled($this->ends_at) && ! $this->ends_at->isFuture()) {
            return OfferState::Ended;
        }

        if ($this->starts_at->isFuture()) {
            return OfferState::Scheduled;
        }

        if (filled($this->max_redemptions) && $this->redemptionsCount() >= $this->max_redemptions) {
            return OfferState::Full;
        }

        return OfferState::Live;
    }

    public function canEnd(): bool
    {
        return $this->state() !== OfferState::Ended;
    }

    /** An offer someone claimed may still be redeemed by a checkout already open, so it can only end. */
    public function canDelete(): bool
    {
        return $this->claimsCount() === 0;
    }

    private function claimsCount(): int
    {
        if ($this->hasAttribute('accounts_count')) {
            return (int) $this->accounts_count;
        }

        return $this->accounts()->count();
    }

    private function redemptionsCount(): int
    {
        if ($this->hasAttribute('redemptions_count')) {
            return (int) $this->redemptions_count;
        }

        return $this->redemptions()->count();
    }

    /**
     * Offers without a trial: a coupon, the promotion code field, or both.
     */
    public function scopeWithoutTrial(Builder $query): Builder
    {
        return $query->where(fn (Builder $query): Builder => $query->whereNull('offers.trial_days')->orWhere('offers.trial_days', 0));
    }

    /**
     * The available offer with exactly this slug, for an account when one is
     * given. MySQL compares strings without case, so the match is confirmed
     * here, where both engines agree.
     */
    public static function findAvailable(string $slug, ?Account $account = null): ?self
    {
        $offers = filled($account) ? self::availableTo($account) : self::available();

        return $offers->where('slug', $slug)->get()->firstWhere('slug', $slug);
    }

    /**
     * The key of the offer's copy in lang/<locale>/offers.php.
     */
    public function langKey(): string
    {
        return Str::replace('-', '_', $this->slug);
    }
}
