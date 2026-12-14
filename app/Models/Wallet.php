<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Billing\Currency;
use App\Enums\Wallet\TransactionType;
use Carbon\CarbonInterface;
use Closure;
use Database\Factories\WalletFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class Wallet extends Model
{
    /** @use HasFactory<WalletFactory> */
    use HasFactory, HasUuids;

    public const array NO_PENDING_AUTO_TOP_UP = [
        'auto_top_up_pending_payment_intent_id' => null,
        'auto_top_up_pending_at' => null,
        'auto_top_up_pending_amount_micros' => null,
        'auto_top_up_pending_payment' => null,
    ];

    public const int DEADLOCK_ATTEMPTS = 3;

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

    /**
     * @template TResult
     *
     * @param  Closure(self): TResult  $work
     * @return TResult
     */
    public static function locked(string $walletId, Closure $work): mixed
    {
        return DB::transaction(
            fn (): mixed => $work(self::query()->lockForUpdate()->findOrFail($walletId)),
            attempts: self::DEADLOCK_ATTEMPTS,
        );
    }

    /**
     * @return array{auto_top_up_enabled: false, auto_top_up_failed_at: CarbonInterface}
     */
    public static function stoppedAutoTopUp(): array
    {
        return ['auto_top_up_enabled' => false, 'auto_top_up_failed_at' => now()];
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(WalletTransaction::class);
    }

    public function ledgerSumMicros(): int
    {
        return (int) $this->transactions()->sum('amount_micros');
    }

    public function autoTopUpMonthTotalMicros(): int
    {
        $monthStart = now($this->account->owner->timezone)->startOfMonth()->utc();

        $creditedMicros = (int) $this->transactions()
            ->where('type', TransactionType::AutoTopUp)
            ->where('created_at', '>=', $monthStart)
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

        return filled($this->auto_top_up_payment_method_id);
    }

    public function isAutoTopUpDue(): bool
    {
        if (! $this->isAutoTopUpArmed()) {
            return false;
        }

        if (filled($this->auto_top_up_pending_at)) {
            return false;
        }

        if ($this->balance_micros >= (int) $this->auto_top_up_threshold_micros) {
            return false;
        }

        return $this->account->hasActiveSubscription();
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

    public function autoTopUpWouldExceedMonthlyLimit(): bool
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
