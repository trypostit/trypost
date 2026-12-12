<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Enums\Wallet\Operation;
use App\Enums\Wallet\TransactionType;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Jobs\PostHog\TrackWalletChargeBlocked;
use App\Jobs\Wallet\CheckWalletBalance;
use App\Models\Account;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Models\Workspace;
use App\Services\PostHogService;
use App\Support\Wallet\WalletBilling;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ChargeWallet
{
    public function __construct(private RecordWalletEntry $recordWalletEntry) {}

    /**
     * @param  array<string, mixed>  $meta
     */
    public function execute(
        Account $account,
        Operation $operation,
        int $quantity,
        ?Model $chargeable = null,
        ?Workspace $workspace = null,
        array $meta = [],
        ?string $idempotencyKey = null,
        bool $reusesUnrefundedCharge = false,
        ?int $segment = null,
    ): ?WalletTransaction {
        if (! WalletBilling::isEnabled()) {
            return null;
        }

        $costMicros = $operation->costMicros($quantity);

        if ($costMicros === 0) {
            return null;
        }

        $wallet = $account->wallet;

        try {
            return DB::transaction(function () use ($wallet, $operation, $quantity, $costMicros, $chargeable, $workspace, $meta, $idempotencyKey, $reusesUnrefundedCharge, $segment): WalletTransaction {
                $lockedWallet = Wallet::query()->lockForUpdate()->findOrFail($wallet->id);
                $attempt = 1;

                if (filled($idempotencyKey)) {
                    $previousCharges = $this->chargesFor($idempotencyKey);
                    $unrefundedCharge = $previousCharges->where('wallet_id', $lockedWallet->id)->last();

                    if ($this->canResend($unrefundedCharge, $reusesUnrefundedCharge)) {
                        return $this->resend($unrefundedCharge);
                    }

                    $attempt = (int) $previousCharges->max('attempt') + 1;
                }

                if ($lockedWallet->balance_micros < $costMicros) {
                    throw new InsufficientBalanceException($costMicros, $lockedWallet->balance_micros);
                }

                return $this->recordWalletEntry->execute($lockedWallet, TransactionType::Charge, -$costMicros, [
                    'workspace_id' => $workspace?->id,
                    'operation' => $operation,
                    'quantity' => $quantity,
                    'unit_price_micros' => $operation->priceMicros(),
                    'chargeable_type' => $chargeable?->getMorphClass(),
                    'chargeable_id' => $chargeable?->getKey(),
                    'idempotency_key' => $idempotencyKey,
                    'attempt' => $attempt,
                    'segment' => $segment,
                    'meta' => filled($meta) ? $meta : null,
                ]);
            }, attempts: WalletBilling::DEADLOCK_ATTEMPTS);
        } catch (InsufficientBalanceException $exception) {
            CheckWalletBalance::dispatch($wallet);
            $this->trackChargeBlocked($wallet, $operation);

            throw $exception;
        }
    }

    private function canResend(?WalletTransaction $charge, bool $reusesUnrefundedCharge): bool
    {
        if (! $reusesUnrefundedCharge) {
            return false;
        }

        return $charge?->hasUnrefundedAmount() === true;
    }

    public function assertCovers(Account $account, int $costMicros, Operation $operation): void
    {
        if (! WalletBilling::isEnabled()) {
            return;
        }

        $wallet = $account->wallet;

        if ($wallet->balance_micros >= $costMicros) {
            return;
        }

        CheckWalletBalance::dispatch($wallet);
        $this->trackChargeBlocked($wallet, $operation);

        throw new InsufficientBalanceException($costMicros, $wallet->balance_micros);
    }

    public function affordableQuantity(Account $account, Operation $operation, int $wanted): int
    {
        if (! WalletBilling::isEnabled()) {
            return $wanted;
        }

        return min($wanted, intdiv($account->wallet->balance_micros, $operation->priceMicros()));
    }

    public function hasUnrefundedCharge(Account $account, string $idempotencyKey): bool
    {
        return $this->chargesFor($idempotencyKey, $account->wallet)->last()?->hasUnrefundedAmount() === true;
    }

    public function markChargesConfirmedMissing(Account $account, string $idempotencyKey): void
    {
        $wallet = $account->wallet;

        DB::transaction(function () use ($wallet, $idempotencyKey): void {
            Wallet::query()->lockForUpdate()->findOrFail($wallet->id);

            $this->chargesFor($idempotencyKey, $wallet)
                ->whereNull('settled_at')
                ->each(fn (WalletTransaction $charge) => $charge->markConfirmedMissing());
        }, attempts: WalletBilling::DEADLOCK_ATTEMPTS);
    }

    private function trackChargeBlocked(Wallet $wallet, Operation $operation): void
    {
        rescue(function () use ($wallet, $operation): void {
            TrackWalletChargeBlocked::dispatchIf(
                PostHogService::isEnabled() && Cache::add("wallet:charge-blocked:{$wallet->id}", true, now()->addHour()),
                (string) $wallet->account_id,
                $operation,
            );
        });
    }

    /** Its request goes out again, so a confirmation that the first one never reached X no longer covers it. */
    private function resend(WalletTransaction $charge): WalletTransaction
    {
        if (blank($charge->settled_at)) {
            $charge->markResent();
        }

        return $charge;
    }

    /**
     * @return Collection<int, WalletTransaction>
     */
    private function chargesFor(string $idempotencyKey, ?Wallet $wallet = null): Collection
    {
        return WalletTransaction::query()
            ->where('type', TransactionType::Charge)
            ->where('idempotency_key', $idempotencyKey)
            ->when(filled($wallet), fn (Builder $query): Builder => $query->whereBelongsTo($wallet))
            ->orderBy('attempt')
            ->get();
    }
}
