<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Wallet\WalletOperation;
use App\Enums\Wallet\WalletTransactionType;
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
        'refunds_id',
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
            'type' => WalletTransactionType::class,
            'operation' => WalletOperation::class,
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

    public function chargeable(): MorphTo
    {
        return $this->morphTo();
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(self::class, 'refunds_id');
    }

    public function refundedMicros(): int
    {
        return (int) $this->refunds()->sum('amount_micros');
    }

    public function scopeUnsettled(Builder $query): Builder
    {
        return $query->whereNull('settled_at');
    }

    private function onlySettles(): bool
    {
        $changes = $this->getDirty();

        if (blank($changes) || ! array_key_exists('settled_at', $changes)) {
            return false;
        }

        if ($this->getOriginal('settled_at') !== null) {
            return false;
        }

        unset($changes['settled_at']);

        if (array_keys($changes) === []) {
            return true;
        }

        return array_keys($changes) === ['meta'] && $this->metaOnlyGainsPostId();
    }

    private function metaOnlyGainsPostId(): bool
    {
        $before = $this->getOriginal('meta');
        $before = is_string($before) ? json_decode($before, true) : $before;
        $after = $this->meta ?? [];

        unset($after['x_post_id']);

        return ($before ?? []) == $after;
    }
}
