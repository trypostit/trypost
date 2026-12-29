<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Billing\Interval;
use App\Enums\Plan\Slug;
use Database\Factories\PlanFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Plan extends Model
{
    /** @use HasFactory<PlanFactory> */
    use HasFactory, HasUuids;

    protected $fillable = [
        'slug',
        'name',
        'stripe_monthly_price_id',
        'stripe_yearly_price_id',
        'included_channels',
        'bills_extra_channels',
        'sort',
        'is_archived',
    ];

    protected function casts(): array
    {
        return [
            'slug' => Slug::class,
            'is_archived' => 'boolean',
            'included_channels' => 'integer',
            'bills_extra_channels' => 'boolean',
            'sort' => 'integer',
        ];
    }

    public function accounts(): HasMany
    {
        return $this->hasMany(Account::class);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_archived', false);
    }

    public function scopeBillsPerChannel(Builder $query, bool $bills = true): Builder
    {
        return $query->where('bills_extra_channels', $bills);
    }

    /**
     * @param  array<int, string>  $priceIds
     */
    public function scopeForStripePrices(Builder $query, array $priceIds): Builder
    {
        return $query->where(function (Builder $query) use ($priceIds): void {
            $query->whereIn('stripe_monthly_price_id', $priceIds)
                ->orWhereIn('stripe_yearly_price_id', $priceIds);
        });
    }

    public static function perChannel(): self
    {
        return self::active()->billsPerChannel()->firstOrFail();
    }

    public static function intervalForStripePrice(?string $stripePriceId): ?Interval
    {
        if (blank($stripePriceId)) {
            return null;
        }

        return transform(
            self::forStripePrices([$stripePriceId])->first(),
            fn (Plan $plan): Interval => Interval::forPrice($plan, $stripePriceId),
        );
    }
}
