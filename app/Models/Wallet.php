<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Billing\Currency;
use App\Enums\Wallet\WalletTransactionType;
use App\Support\Timezone;
use Database\Factories\WalletFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Wallet extends Model
{
    /** @use HasFactory<WalletFactory> */
    use HasFactory, HasUuids;

    public const array NO_PENDING_AUTO_TOP_UP = [
        'auto_top_up_pending_intent_id' => null,
        'auto_top_up_pending_at' => null,
        'auto_top_up_pending_amount_micros' => null,
        'auto_top_up_pending_charge' => null,
    ];

    protected $attributes = [
        'balance_micros' => 0,
        'auto_top_up_enabled' => false,
    ];

    protected $fillable = [
        'account_id',
        'balance_micros',
        'auto_top_up_enabled',
        'auto_top_up_threshold_micros',
        'auto_top_up_amount_micros',
        'auto_top_up_monthly_limit_micros',
        'auto_top_up_payment_method_id',
        'auto_top_up_currency',
        'auto_top_up_pending_intent_id',
        'auto_top_up_pending_at',
        'auto_top_up_pending_amount_micros',
        'auto_top_up_pending_charge',
        'auto_top_up_failed_at',
        'low_balance_notified_at',
    ];

    protected function casts(): array
    {
        return [
            'balance_micros' => 'integer',
            'auto_top_up_enabled' => 'boolean',
            'auto_top_up_threshold_micros' => 'integer',
            'auto_top_up_amount_micros' => 'integer',
            'auto_top_up_monthly_limit_micros' => 'integer',
            'auto_top_up_pending_at' => 'immutable_datetime',
            'auto_top_up_currency' => Currency::class,
            'auto_top_up_pending_amount_micros' => 'integer',
            'auto_top_up_pending_charge' => 'array',
            'auto_top_up_failed_at' => 'immutable_datetime',
            'low_balance_notified_at' => 'immutable_datetime',
        ];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class);
    }

    public function autoTopUpMonthTotalMicros(): int
    {
        $monthStart = now($this->account->owner?->timezone ?? Timezone::DEFAULT)->startOfMonth()->utc();

        $creditedMicros = (int) $this->transactions()
            ->where('type', WalletTransactionType::AutoTopUp)
            ->where('created_at', '>=', $monthStart)
            ->sum('amount_micros');

        return $creditedMicros + $this->pendingAutoTopUpMicros();
    }

    public function topUpCurrency(): Currency
    {
        return $this->auto_top_up_currency ?? Currency::Usd;
    }

    public function wasEverCredited(): bool
    {
        return $this->transactions()
            ->where(fn (Builder $query) => $query
                ->whereIn('type', [WalletTransactionType::TopUp, WalletTransactionType::AutoTopUp])
                ->orWhere(fn (Builder $adjustment) => $adjustment->where('type', WalletTransactionType::Adjustment)->where('amount_micros', '>', 0)))
            ->exists();
    }

    public function autoTopUpIsArmed(): bool
    {
        if (! $this->auto_top_up_enabled || filled($this->auto_top_up_failed_at)) {
            return false;
        }

        return filled($this->auto_top_up_payment_method_id);
    }

    public function autoTopUpCovers(): bool
    {
        if (! $this->autoTopUpIsArmed()) {
            return false;
        }

        if (filled($this->auto_top_up_pending_at)) {
            return true;
        }

        return ! $this->autoTopUpPassesMonthlyLimit();
    }

    /** Only a top-up that starts before the posts go out funds them: the balance must already be under the threshold. */
    public function autoTopUpFunds(int $costMicros): bool
    {
        if (! $this->autoTopUpCovers()) {
            return false;
        }

        if (filled($this->auto_top_up_pending_at)) {
            return $this->balance_micros + $this->pendingAutoTopUpMicros() >= $costMicros;
        }

        if ($this->balance_micros >= (int) $this->auto_top_up_threshold_micros) {
            return false;
        }

        return $this->balance_micros + (int) $this->auto_top_up_amount_micros >= $costMicros;
    }

    public function autoTopUpPassesMonthlyLimit(): bool
    {
        if (blank($this->auto_top_up_monthly_limit_micros)) {
            return false;
        }

        return $this->autoTopUpMonthTotalMicros() + (int) $this->auto_top_up_amount_micros > $this->auto_top_up_monthly_limit_micros;
    }

    private function pendingAutoTopUpMicros(): int
    {
        if (blank($this->auto_top_up_pending_at)) {
            return 0;
        }

        return (int) $this->auto_top_up_pending_amount_micros;
    }
}
