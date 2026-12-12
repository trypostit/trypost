<?php

declare(strict_types=1);

namespace App\Models;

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
use LogicException;

class WalletTransaction extends Model
{
    /** @use HasFactory<WalletTransactionFactory> */
    use HasFactory, HasUuids;

    public const UPDATED_AT = null;

    public const string UNCONFIRMED_AT = 'unconfirmed_at';

    public const string CONFIRMED_MISSING_AT = 'confirmed_missing_at';

    public const string RESENT_AT = 'resent_at';

    public const string REFUNDED_PAYMENT_INTENT_ID = 'refunded_payment_intent_id';

    public const string DISPUTED_PAYMENT_INTENT_ID = 'disputed_payment_intent_id';

    private const array STAMPS = [self::UNCONFIRMED_AT, self::CONFIRMED_MISSING_AT, self::RESENT_AT];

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
        'actor_id',
        'meta',
        'settled_at',
        'unconfirmed_at',
        'confirmed_missing_at',
        'resent_at',
    ];

    protected static function booted(): void
    {
        static::deleting(function (): never {
            throw new LogicException('Wallet transactions are append-only and cannot be deleted.');
        });

        static::updating(function (WalletTransaction $transaction): void {
            if (! $transaction->onlySettlesOrStamps()) {
                throw new LogicException('Wallet transactions are append-only: only settled_at and the stamps can be set, once.');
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
        return (int) $this->refunds()->sum('amount_micros');
    }

    public function hasUnrefundedAmount(): bool
    {
        return abs($this->amount_micros) > $this->refundedMicros();
    }

    public function stamp(string $column): void
    {
        if (filled($this->{$column})) {
            return;
        }

        $this->update([$column => now()]);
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
        return filled($this->resent_at);
    }

    public function scopeUnsettled(Builder $query): Builder
    {
        return $query->whereNull('settled_at');
    }

    /**
     * The only writes after insert: settling once (an X create may then learn
     * its X post id) and, before that, stamping what happened to the request.
     * Each is set once and never changed or cleared.
     */
    private function onlySettlesOrStamps(): bool
    {
        if (filled($this->getOriginal('settled_at'))) {
            return false;
        }

        if ($this->isDirty('settled_at')) {
            return $this->onlySets(['settled_at', 'x_post_id']);
        }

        return $this->onlySets(self::STAMPS);
    }

    /**
     * @param  list<string>  $columns
     */
    private function onlySets(array $columns): bool
    {
        $changes = collect($this->getDirty())->keys();

        if ($changes->diff($columns)->isNotEmpty()) {
            return false;
        }

        return $changes->every(fn (string $column): bool => blank($this->getOriginal($column)) && filled($this->{$column}));
    }
}
