<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Wallet\Operation;
use App\Enums\Wallet\TransactionType;
use App\Observers\WalletTransactionObserver;
use Carbon\CarbonInterface;
use Database\Factories\WalletTransactionFactory;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

#[ObservedBy([WalletTransactionObserver::class])]
class WalletTransaction extends Model
{
    /** @use HasFactory<WalletTransactionFactory> */
    use HasFactory, HasUuids;

    public const UPDATED_AT = null;

    protected $fillable = [
        'wallet_id',
        'workspace_id',
        'type',
        'operation',
        'quantity',
        'unit_price_micros',
        'amount_micros',
        'balance_after_micros',
        'chargeable_type',
        'chargeable_id',
        'refunded_transaction_id',
        'idempotency_key',
        'attempt',
        'segment',
        'x_post_id',
        'stripe_payment_intent_id',
        'reversed_payment_intent_id',
        'actor_id',
        'meta',
        'settled_at',
        'unconfirmed_at',
        'confirmed_missing_at',
        'resent_at',
    ];

    protected function casts(): array
    {
        return [
            'type' => TransactionType::class,
            'operation' => Operation::class,
            'quantity' => 'integer',
            'unit_price_micros' => 'integer',
            'amount_micros' => 'integer',
            'balance_after_micros' => 'integer',
            'attempt' => 'integer',
            'segment' => 'integer',
            'meta' => 'array',
            'settled_at' => 'immutable_datetime',
            'unconfirmed_at' => 'immutable_datetime',
            'confirmed_missing_at' => 'immutable_datetime',
            'resent_at' => 'immutable_datetime',
        ];
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(Wallet::class);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    public function chargeable(): MorphTo
    {
        return $this->morphTo();
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(self::class, 'refunded_transaction_id');
    }

    public function refundedMicros(): int
    {
        if ($this->hasAttribute('refunded_micros')) {
            return (int) $this->refunded_micros;
        }

        return (int) $this->refunds()->sum('amount_micros');
    }

    /**
     * Read under the wallet lock, never from a refund sum the charge was
     * loaded with: a refund recorded since then would be paid out twice.
     */
    public function refundableMicrosFromLedger(): int
    {
        return abs($this->amount_micros) - (int) $this->refunds()->sum('amount_micros');
    }

    public function hasUnrefundedAmount(): bool
    {
        return $this->refundableMicros() > 0;
    }

    public function markUnanswered(): void
    {
        $this->stamp('unconfirmed_at');
    }

    /**
     * A confirmation after a resend X left unanswered moves forward, at least a
     * second past the resend, so it reads as the later of the two: stamps keep
     * whole seconds, and a tie reads as resent.
     */
    public function markConfirmedMissing(): void
    {
        if (! $this->wasConfirmedMissing()) {
            $this->stamp('confirmed_missing_at');

            return;
        }

        if ($this->wasResent()) {
            $this->update(['confirmed_missing_at' => now()->max($this->resent_at->addSecond())]);
        }
    }

    public function markResent(): void
    {
        if (blank($this->resent_at)) {
            $this->stamp('resent_at');

            return;
        }

        if (! $this->wasResent()) {
            $this->update(['resent_at' => now()->max($this->confirmed_missing_at)]);
        }
    }

    public function wasConfirmedMissing(): bool
    {
        return filled($this->confirmed_missing_at);
    }

    public function wentUnanswered(): bool
    {
        return filled($this->unconfirmed_at);
    }

    public function wasResent(): bool
    {
        if (blank($this->resent_at)) {
            return false;
        }

        if (! $this->wasConfirmedMissing()) {
            return true;
        }

        return $this->resent_at->greaterThanOrEqualTo($this->confirmed_missing_at);
    }

    public function isConfirmedMissingNotResent(): bool
    {
        return $this->wasConfirmedMissing() && ! $this->wasResent();
    }

    public function scopeUnsettled(Builder $query): Builder
    {
        return $query->whereNull('settled_at');
    }

    public function scopeSettled(Builder $query): Builder
    {
        return $query->whereNotNull('settled_at');
    }

    public function scopeCharges(Builder $query): Builder
    {
        return $query->where('wallet_transactions.type', TransactionType::Charge);
    }

    public function scopeUsageCharges(Builder $query): Builder
    {
        return $query
            ->whereIn('wallet_transactions.type', [TransactionType::Charge, TransactionType::Adjustment])
            ->whereNotNull('wallet_transactions.operation');
    }

    public function scopeXPostCreates(Builder $query): Builder
    {
        return $query->whereIn('wallet_transactions.operation', Operation::xPostCreates());
    }

    public function scopeXPostCreateCharges(Builder $query): Builder
    {
        return $query->usageCharges()->xPostCreates();
    }

    public function scopeUnrefunded(Builder $query): Builder
    {
        return $query->whereDoesntHave('refunds');
    }

    /** Loads the sum `refundedMicros()` reads, so it runs no query of its own. */
    public function scopeWithRefundedMicros(Builder $query): Builder
    {
        return $query->withSum('refunds as refunded_micros', 'amount_micros');
    }

    public function scopeWithIdempotencyKey(Builder $query, string $idempotencyKey): Builder
    {
        return $query->where('wallet_transactions.idempotency_key', $idempotencyKey);
    }

    public function scopeCreditedBy(Builder $query, string $paymentIntentId): Builder
    {
        return $query->where('wallet_transactions.stripe_payment_intent_id', $paymentIntentId);
    }

    public function scopeCreatedSince(Builder $query, CarbonInterface $since): Builder
    {
        return $query->where('wallet_transactions.created_at', '>=', $since);
    }

    private function refundableMicros(): int
    {
        return abs($this->amount_micros) - $this->refundedMicros();
    }

    private function stamp(string $column): void
    {
        if (filled($this->{$column})) {
            return;
        }

        $this->update([$column => now()]);
    }
}
