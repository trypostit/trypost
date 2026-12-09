<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Wallet\WalletTransactionType;
use Database\Factories\WalletFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Wallet extends Model
{
    /** @use HasFactory<WalletFactory> */
    use HasFactory, HasUuids;

    protected $fillable = [
        'account_id',
        'balance_micros',
        'auto_top_up_enabled',
        'auto_top_up_threshold_micros',
        'auto_top_up_amount_micros',
        'auto_top_up_monthly_limit_micros',
        'auto_top_up_payment_method_id',
        'auto_top_up_pending_intent_id',
        'auto_top_up_pending_at',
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
            ->where('type', WalletTransactionType::AutoTopUp)
            ->where('created_at', '>=', $monthStart)
            ->sum('amount_micros');

        return $creditedMicros + $this->pendingAutoTopUpMicros();
    }

    public function autoTopUpPassesMonthlyLimit(): bool
    {
        if ($this->auto_top_up_monthly_limit_micros === null) {
            return false;
        }

        return $this->autoTopUpMonthTotalMicros() + (int) $this->auto_top_up_amount_micros > $this->auto_top_up_monthly_limit_micros;
    }

    private function pendingAutoTopUpMicros(): int
    {
        if (blank($this->auto_top_up_pending_at)) {
            return 0;
        }

        return (int) $this->auto_top_up_amount_micros;
    }
}
