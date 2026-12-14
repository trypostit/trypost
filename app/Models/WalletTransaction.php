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

    private const array STAMPS = ['unconfirmed_at', 'confirmed_missing_at', 'resent_at'];

    private const array FORWARD_STAMPS = ['confirmed_missing_at', 'resent_at'];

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

    protected static function booted(): void
    {
        static::deleting(function (): never {
            throw new LogicException('Wallet transactions are append-only and cannot be deleted.');
        });

        static::updating(function (WalletTransaction $transaction): void {
            if (! $transaction->onlySettlesOrStamps()) {
                throw new LogicException('Wallet transactions are append-only: only settled_at and the stamps can be set, and a stamp only moves forward.');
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

    public function scopeUnsettled(Builder $query): Builder
    {
        return $query->whereNull('settled_at');
    }

    public function scopeXPostCreateCharges(Builder $query): Builder
    {
        return $query
            ->whereIn('type', [TransactionType::Charge, TransactionType::Adjustment])
            ->whereIn('operation', Operation::xPostCreates());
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

        return $changes->every(fn (string $column): bool => $this->setsOnceOrMovesForward($column));
    }

    private function setsOnceOrMovesForward(string $column): bool
    {
        if (blank($this->{$column})) {
            return false;
        }

        $original = $this->getOriginal($column);

        if (blank($original)) {
            return true;
        }

        return in_array($column, self::FORWARD_STAMPS, true) && $this->{$column}->greaterThan($original);
    }
}
