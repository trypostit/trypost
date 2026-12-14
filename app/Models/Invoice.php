<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Billing\Currency;
use App\Enums\Billing\Interval;
use App\Enums\Invoice\BillingReason;
use App\Enums\Invoice\Kind;
use App\Enums\Invoice\Status;
use Carbon\CarbonInterface;
use Database\Factories\InvoiceFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Invoice extends Model
{
    /** @use HasFactory<InvoiceFactory> */
    use HasFactory, HasUuids;

    protected $fillable = [
        'account_id',
        'stripe_id',
        'stripe_customer_id',
        'stripe_subscription_id',
        'number',
        'status',
        'kind',
        'billing_reason',
        'plan_id',
        'stripe_price_id',
        'interval',
        'offer_id',
        'currency',
        'subtotal',
        'discount_amount',
        'total',
        'amount_due',
        'amount_paid',
        'amount_remaining',
        'amount_refunded',
        'usd_rate',
        'discount_usd',
        'amount_paid_usd',
        'amount_refunded_usd',
        'settlement_currency',
        'stripe_exchange_rate',
        'fee',
        'net',
        'fee_usd',
        'net_usd',
        'customer_country',
        'card_brand',
        'card_country',
        'period_start',
        'period_end',
        'finalized_at',
        'paid_at',
        'refunded_at',
        'voided_at',
        'marked_uncollectible_at',
        'stripe_created_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => Status::class,
            'kind' => Kind::class,
            'billing_reason' => BillingReason::class,
            'interval' => Interval::class,
            'currency' => Currency::class,
            'settlement_currency' => Currency::class,
            'subtotal' => 'integer',
            'discount_amount' => 'integer',
            'total' => 'integer',
            'amount_due' => 'integer',
            'amount_paid' => 'integer',
            'amount_remaining' => 'integer',
            'amount_refunded' => 'integer',
            'usd_rate' => 'float',
            'discount_usd' => 'integer',
            'amount_paid_usd' => 'integer',
            'amount_refunded_usd' => 'integer',
            'stripe_exchange_rate' => 'float',
            'fee' => 'integer',
            'net' => 'integer',
            'fee_usd' => 'integer',
            'net_usd' => 'integer',
            'period_start' => 'immutable_datetime',
            'period_end' => 'immutable_datetime',
            'finalized_at' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
            'refunded_at' => 'immutable_datetime',
            'voided_at' => 'immutable_datetime',
            'marked_uncollectible_at' => 'immutable_datetime',
            'stripe_created_at' => 'immutable_datetime',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class);
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    public function scopePaid(Builder $query): Builder
    {
        return $query->where('amount_paid', '>', 0)->whereNotNull('paid_at');
    }

    public function scopeLatestPaidFirst(Builder $query): Builder
    {
        return $query->paid()->latest('paid_at')->latest('id');
    }

    public function scopePaidBetween(Builder $query, CarbonInterface $from, CarbonInterface $until): Builder
    {
        return $query->paid()->whereBetween('paid_at', [$from, $until]);
    }

    public function scopeSettledInUsd(Builder $query): Builder
    {
        return $query->paid()->where('currency', Currency::Usd->value)->whereNotNull('stripe_exchange_rate');
    }

    public function scopeRefundedBetween(Builder $query, CarbonInterface $from, CarbonInterface $until): Builder
    {
        return $query->where('amount_refunded', '>', 0)->whereBetween('refunded_at', [$from, $until]);
    }

    public static function nearestUsdExchangeRate(CarbonInterface $at): ?float
    {
        $before = self::query()->settledInUsd()->where('paid_at', '<=', $at)->latest('paid_at')->first(['paid_at', 'stripe_exchange_rate']);
        $after = self::query()->settledInUsd()->where('paid_at', '>', $at)->oldest('paid_at')->first(['paid_at', 'stripe_exchange_rate']);

        return collect([$before, $after])
            ->filter()
            ->sortBy(fn (Invoice $invoice): float => $invoice->paid_at->diffInSeconds($at, true))
            ->first()
            ?->stripe_exchange_rate;
    }
}
