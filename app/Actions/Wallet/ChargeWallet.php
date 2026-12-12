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
use App\Support\Wallet\ChargeKey;
use App\Support\Wallet\WalletBilling;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ChargeWallet
{
    private const int KEY_PROBE_BATCH = 10;

    public function __construct(
        private RecordWalletEntry $recordWalletEntry,
        private RefundWalletCharge $refundWalletCharge,
    ) {}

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
        bool $reusesUnrefundedCharge = true,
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
            return DB::transaction(function () use ($wallet, $operation, $quantity, $costMicros, $chargeable, $workspace, $meta, $idempotencyKey, $reusesUnrefundedCharge): WalletTransaction {
                $lockedWallet = Wallet::query()->lockForUpdate()->findOrFail($wallet->id);
                $storedKey = null;

                if (filled($idempotencyKey)) {
                    $previousCharges = $this->chargesFor($idempotencyKey, forUpdate: true);
                    $unrefundedCharge = $previousCharges->where('wallet_id', $lockedWallet->id)->last();

                    if ($reusesUnrefundedCharge && filled($unrefundedCharge) && $this->refundWalletCharge->refundableMicros($unrefundedCharge) > 0) {
                        return $this->markResent($unrefundedCharge);
                    }

                    $storedKey = ChargeKey::forAttempt($idempotencyKey, $previousCharges->count() + 1);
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
                    'idempotency_key' => $storedKey,
                    'meta' => filled($meta) ? $meta : null,
                ]);
            }, attempts: WalletBilling::DEADLOCK_ATTEMPTS);
        } catch (InsufficientBalanceException $exception) {
            CheckWalletBalance::dispatch($wallet);
            $this->trackChargeBlocked($wallet, $operation);

            throw $exception;
        }
    }

    public function assertCovers(Account $account, int $costMicros, Operation $operation): void
    {
        if (! WalletBilling::isEnabled()) {
            return;
        }

        $wallet = $account->wallet()->first();
        $balanceMicros = (int) $wallet?->balance_micros;

        if ($balanceMicros >= $costMicros) {
            return;
        }

        if (filled($wallet)) {
            CheckWalletBalance::dispatch($wallet);
            $this->trackChargeBlocked($wallet, $operation);
        }

        throw new InsufficientBalanceException($costMicros, $balanceMicros);
    }

    public function hasUnrefundedCharge(Account $account, string $idempotencyKey): bool
    {
        if (! WalletBilling::isEnabled()) {
            return false;
        }

        $unrefundedCharge = $this->chargesFor($idempotencyKey, forUpdate: false)->where('wallet_id', $account->wallet()->value('id'))->last();

        if (blank($unrefundedCharge)) {
            return false;
        }

        return $unrefundedCharge->hasUnrefundedAmount();
    }

    public function markChargesConfirmedMissing(Account $account, string $idempotencyKey): void
    {
        if (! WalletBilling::isEnabled()) {
            return;
        }

        $wallet = $account->wallet()->first();

        if (blank($wallet)) {
            return;
        }

        DB::transaction(function () use ($wallet, $idempotencyKey): void {
            Wallet::query()->lockForUpdate()->findOrFail($wallet->id);

            $this->chargesFor($idempotencyKey, forUpdate: true)
                ->where('wallet_id', $wallet->id)
                ->whereNull('settled_at')
                ->each(fn (WalletTransaction $charge) => $charge->stamp(WalletTransaction::CONFIRMED_MISSING));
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
    private function markResent(WalletTransaction $charge): WalletTransaction
    {
        if (blank($charge->settled_at)) {
            $charge->stamp(WalletTransaction::RESENT);
        }

        return $charge;
    }

    /**
     * @return Collection<int, WalletTransaction>
     */
    private function chargesFor(string $idempotencyKey, bool $forUpdate): Collection
    {
        $charges = collect();

        do {
            $batch = WalletTransaction::query()
                ->where('type', TransactionType::Charge)
                ->whereIn('idempotency_key', ChargeKey::attempts($idempotencyKey, $charges->count() + 1, self::KEY_PROBE_BATCH))
                ->when($forUpdate, fn (Builder $query): Builder => $query->lockForUpdate())
                ->get();

            $charges = $charges->concat($batch);
        } while ($batch->count() === self::KEY_PROBE_BATCH);

        return $charges
            ->sortBy(fn (WalletTransaction $charge): ?int => ChargeKey::attemptOf($charge->idempotency_key, $idempotencyKey))
            ->values();
    }
}
