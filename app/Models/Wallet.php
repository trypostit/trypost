<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Billing\Currency;
use App\Enums\Wallet\Operation;
use App\Enums\Wallet\TransactionType;
use App\Support\Wallet\WalletBilling;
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

    public const int AUTO_TOP_UP_STALE_AFTER_MINUTES = 60;

    public const array NO_PENDING_AUTO_TOP_UP = [
        'auto_top_up_pending_payment_intent_id' => null,
        'auto_top_up_pending_at' => null,
        'auto_top_up_pending_amount_micros' => null,
        'auto_top_up_pending_payment' => null,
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
        'auto_top_up_pending_payment_intent_id',
        'auto_top_up_pending_at',
        'auto_top_up_pending_amount_micros',
        'auto_top_up_pending_payment',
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
            'auto_top_up_pending_payment' => 'array',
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
        $monthStart = now($this->account->owner->timezone)->startOfMonth()->utc();

        $creditedMicros = (int) $this->transactions()
            ->where('type', TransactionType::AutoTopUp)
            ->createdSince($monthStart)
            ->sum('amount_micros');

        return $creditedMicros + $this->pendingAutoTopUpMicros();
    }

    public function autoTopUpCurrency(): Currency
    {
        return $this->auto_top_up_currency ?? Currency::Usd;
    }

    public function wasEverCredited(): bool
    {
        return $this->transactions()
            ->where(fn (Builder $query) => $query
                ->whereIn('type', [TransactionType::TopUp, TransactionType::AutoTopUp])
                ->orWhere(fn (Builder $adjustment) => $adjustment->where('type', TransactionType::Adjustment)->where('amount_micros', '>', 0)))
            ->exists();
    }

    public function isAutoTopUpArmed(): bool
    {
        if (! $this->auto_top_up_enabled) {
            return false;
        }

        if (filled($this->auto_top_up_failed_at)) {
            return false;
        }

        return $this->hasSavedCard();
    }

    public function scopeWithStaleAutoTopUp(Builder $query): Builder
    {
        return $query->where('auto_top_up_pending_at', '<', now()->subMinutes(self::AUTO_TOP_UP_STALE_AFTER_MINUTES));
    }

    public function hasStaleAutoTopUp(): bool
    {
        if (blank($this->auto_top_up_pending_at)) {
            return false;
        }

        return $this->auto_top_up_pending_at->isBefore(now()->subMinutes(self::AUTO_TOP_UP_STALE_AFTER_MINUTES));
    }

    public function hasSavedCard(): bool
    {
        return filled($this->auto_top_up_payment_method_id);
    }

    /** A charge refused for balance starts a top-up above the threshold too, while the balance still falls short of that charge. */
    public function isAutoTopUpDue(?int $refusedCostMicros = null): bool
    {
        if (! $this->isAutoTopUpArmed()) {
            return false;
        }

        if (filled($this->auto_top_up_pending_at)) {
            return false;
        }

        if (! $this->isShortForAutoTopUp($refusedCostMicros)) {
            return false;
        }

        return $this->account->hasActiveSubscription();
    }

    private function isShortForAutoTopUp(?int $refusedCostMicros): bool
    {
        if ($this->balance_micros < (int) $this->auto_top_up_threshold_micros) {
            return true;
        }

        return $this->balance_micros < (int) $refusedCostMicros;
    }

    public function canAutoTopUp(): bool
    {
        if (! $this->isAutoTopUpArmed()) {
            return false;
        }

        if (filled($this->auto_top_up_pending_at)) {
            return true;
        }

        return ! $this->autoTopUpWouldExceedMonthlyLimit();
    }

    /** Only a top-up that starts before the posts go out funds them: the balance must already be under the threshold. */
    public function autoTopUpWouldCover(int $costMicros): bool
    {
        if (! $this->canAutoTopUp()) {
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

    public function covers(Operation $operation, int $quantity = 1): bool
    {
        return $this->balance_micros >= $operation->costMicros($quantity);
    }

    public function isBelowLowBalance(): bool
    {
        return $this->balance_micros < max(WalletBilling::LOW_BALANCE_MICROS, (int) $this->auto_top_up_threshold_micros);
    }

    public function autoTopUpWouldExceedMonthlyLimit(): bool
    {
        if (blank($this->auto_top_up_monthly_limit_micros)) {
            return false;
        }

        return $this->autoTopUpExceedsMonthlyLimitAt($this->autoTopUpMonthTotalMicros());
    }

    public function autoTopUpExceedsMonthlyLimitAt(int $monthTotalMicros): bool
    {
        return $monthTotalMicros + (int) $this->auto_top_up_amount_micros > $this->auto_top_up_monthly_limit_micros;
    }

    private function pendingAutoTopUpMicros(): int
    {
        if (blank($this->auto_top_up_pending_at)) {
            return 0;
        }

        return (int) $this->auto_top_up_pending_amount_micros;
    }
}
