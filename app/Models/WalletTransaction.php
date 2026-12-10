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
        return $this->hasMany(self::class, 'refunds_id');
    }

    public function refundedMicros(): int
    {
        return (int) $this->refunds()->sum('amount_micros');
    }

    public function wasConfirmedMissing(): bool
    {
        return data_get($this->meta, self::CONFIRMED_MISSING) === true;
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
        $changes = array_keys($this->getDirty());

        if ($this->getOriginal('settled_at') !== null) {
            return false;
        }

        if (in_array('settled_at', $changes, true)) {
            return blank(array_diff($changes, ['settled_at', 'meta'])) && $this->metaOnlyGains(['x_post_id']);
        }

        return $changes === ['meta'] && $this->metaOnlyGains(self::STAMPS);
    }

    /**
     * @param  list<string>  $keys
     */
    private function metaOnlyGains(array $keys): bool
    {
        $before = $this->getOriginal('meta');
        $before = (is_string($before) ? json_decode($before, true) : $before) ?? [];
        $after = $this->meta ?? [];

        $kept = Arr::only($after, array_keys($before)) == $before;
        $gained = array_diff(array_keys($after), array_keys($before));

        return $kept && blank(array_diff($gained, $keys));
    }
}
