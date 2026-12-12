<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Wallet\AdjustmentReason;
use App\Enums\Wallet\Operation;
use App\Enums\Wallet\TransactionType;
use Database\Factories\WalletTransactionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Arr;
use LogicException;

class WalletTransaction extends Model
{
    /** @use HasFactory<WalletTransactionFactory> */
    use HasFactory, HasUuids;

    public const UPDATED_AT = null;

    public const string UNCONFIRMED = 'unconfirmed';

    public const string CONFIRMED_MISSING = 'confirmed_missing';

    public const string RESENT = 'resent';

    public const string REFUNDED_PAYMENT_INTENT = 'refunded_payment_intent_id';

    public const string DISPUTED_PAYMENT_INTENT = 'disputed_payment_intent_id';

    private const array STAMPS = [self::UNCONFIRMED, self::CONFIRMED_MISSING, self::RESENT];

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
        'stripe_payment_intent_id',
        'actor_id',
        'meta',
        'settled_at',
    ];

    protected static function booted(): void
    {
        static::deleting(function (): never {
            throw new LogicException('Wallet transactions are append-only and cannot be deleted.');
        });

        static::updating(function (WalletTransaction $transaction): void {
            if (! $transaction->onlySettles()) {
                throw new LogicException('Wallet transactions are append-only: only settled_at can be set, once.');
            }
        });
    }

    protected function casts(): array
    {
        return [
            'type' => TransactionType::class,
            'operation' => Operation::class,
            'quantity' => 'integer',
            'unit_price_micros' => 'integer',
            'amount_micros' => 'integer',
            'balance_after_micros' => 'integer',
            'meta' => 'array',
            'settled_at' => 'immutable_datetime',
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

    public function refundedTransaction(): BelongsTo
    {
        return $this->belongsTo(self::class, 'refunded_transaction_id');
    }

    public function refundedMicros(): int
    {
        return (int) $this->refunds()->sum('amount_micros');
    }

    public function isStanding(): bool
    {
        return abs($this->amount_micros) > $this->refundedMicros();
    }

    public function stamp(string $key): void
    {
        $this->update(['meta' => [...(array) $this->meta, $key => true]]);
    }

    public function wasConfirmedMissing(): bool
    {
        return data_get($this->meta, self::CONFIRMED_MISSING) === true;
    }

    public function wasUnconfirmed(): bool
    {
        return data_get($this->meta, self::UNCONFIRMED) === true;
    }

    public function adjustmentReason(): ?AdjustmentReason
    {
        if ($this->type !== TransactionType::Adjustment) {
            return null;
        }

        if (filled(data_get($this->meta, self::DISPUTED_PAYMENT_INTENT))) {
            return AdjustmentReason::Chargeback;
        }

        if (blank(data_get($this->meta, self::REFUNDED_PAYMENT_INTENT))) {
            return null;
        }

        if ($this->amount_micros < 0) {
            return AdjustmentReason::CardRefund;
        }

        return AdjustmentReason::RefundCanceled;
    }

    public function wasResent(): bool
    {
        return data_get($this->meta, self::RESENT) === true;
    }

    public function scopeUnsettled(Builder $query): Builder
    {
        return $query->whereNull('settled_at');
    }

    /**
     * The only writes after insert: settling once (an X create may then learn
     * its X post id) and, before that, stamping what happened to the request.
     */
    private function onlySettles(): bool
    {
        $changes = collect($this->getDirty())->keys();

        if (filled($this->getOriginal('settled_at'))) {
            return false;
        }

        if ($this->isDirty('settled_at')) {
            return $changes->diff(['settled_at', 'meta'])->isEmpty() && $this->metaOnlyGains(['x_post_id']);
        }

        return $changes->all() === ['meta'] && $this->metaOnlyGains(self::STAMPS);
    }

    /**
     * @param  list<string>  $keys
     */
    private function metaOnlyGains(array $keys): bool
    {
        $before = (array) $this->getOriginal('meta');
        $after = (array) $this->meta;

        $beforeKeys = collect($before)->keys();
        $kept = Arr::only($after, $beforeKeys->all()) == $before;
        $gained = collect($after)->keys()->diff($beforeKeys);

        return $kept && $gained->diff($keys)->isEmpty();
    }
}
