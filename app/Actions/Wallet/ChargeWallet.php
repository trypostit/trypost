<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Enums\Wallet\WalletOperation;
use App\Enums\Wallet\WalletTransactionType;
use App\Exceptions\Wallet\InsufficientBalanceException;
use App\Jobs\PostHog\TrackWalletBalanceBlocked;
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
        WalletOperation $operation,
        int $quantity,
        ?Model $chargeable = null,
        ?Workspace $workspace = null,
        array $meta = [],
        ?string $idempotencyKey = null,
        bool $reusesStandingCharge = true,
    ): ?WalletTransaction {
        if (! WalletBilling::applies()) {
            return null;
        }

        $costMicros = $operation->costOf($quantity);

        if ($costMicros === 0) {
            return null;
        }

        $wallet = $account->walletOrCreate();

        try {
            return DB::transaction(function () use ($wallet, $operation, $quantity, $costMicros, $chargeable, $workspace, $meta, $idempotencyKey, $reusesStandingCharge): WalletTransaction {
                $lockedWallet = Wallet::query()->lockForUpdate()->findOrFail($wallet->id);
                $storedKey = null;

                if (filled($idempotencyKey)) {
                    $previousCharges = $this->chargesFor($idempotencyKey, forUpdate: true);
                    $standingCharge = $previousCharges->where('wallet_id', $lockedWallet->id)->last();

                    if ($reusesStandingCharge && filled($standingCharge) && $this->refundWalletCharge->remainingMicros($standingCharge) > 0) {
                        return $this->markResent($standingCharge);
                    }

                    $storedKey = ChargeKey::forAttempt($idempotencyKey, $previousCharges->count() + 1);
                }

                if ($lockedWallet->balance_micros < $costMicros) {
                    throw new InsufficientBalanceException($costMicros, $lockedWallet->balance_micros);
                }

                $charge = $this->recordWalletEntry->execute($lockedWallet, WalletTransactionType::Charge, -$costMicros, [
                    'workspace_id' => $workspace?->id,
                    'operation' => $operation,
                    'quantity' => $quantity,
                    'unit_price_micros' => $operation->priceMicros(),
                    'chargeable_type' => $chargeable?->getMorphClass(),
                    'chargeable_id' => $chargeable?->getKey(),
                    'idempotency_key' => $storedKey,
                    'meta' => filled($meta) ? $meta : null,
                ]);

                CheckWalletBalance::dispatch($lockedWallet)->afterCommit();

                return $charge;
            }, attempts: WalletBilling::DEADLOCK_ATTEMPTS);
        } catch (InsufficientBalanceException $exception) {
            CheckWalletBalance::dispatch($wallet);
            $this->trackBalanceBlocked($wallet, $operation);

            throw $exception;
        }
    }

    /** A refusal asks the wallet to top up, as a refused charge does. */
    public function assertCovers(Account $account, int $micros, WalletOperation $operation): void
    {
        if (! WalletBilling::applies()) {
            return;
        }

        $wallet = $account->wallet()->first();
        $balanceMicros = (int) $wallet?->balance_micros;

        if ($balanceMicros >= $micros) {
            return;
        }

        if (filled($wallet)) {
            CheckWalletBalance::dispatch($wallet);
            $this->trackBalanceBlocked($wallet, $operation);
        }

        throw new InsufficientBalanceException($micros, $balanceMicros);
    }

    /** A wallet at zero refuses every request; one event an hour says it was blocked. */
    private function trackBalanceBlocked(Wallet $wallet, WalletOperation $operation): void
    {
        rescue(function () use ($wallet, $operation): void {
            TrackWalletBalanceBlocked::dispatchIf(
                PostHogService::isEnabled() && Cache::add("wallet:balance-blocked:{$wallet->id}", true, now()->addHour()),
                (string) $wallet->account_id,
                $operation,
            );
        });
    }

    /** Whether the key's last charge still holds money, so charging it again returns that charge. */
    public function hasStandingCharge(Account $account, string $idempotencyKey): bool
    {
        if (! WalletBilling::applies()) {
            return false;
        }

        $standingCharge = $this->chargesFor($idempotencyKey, forUpdate: false)->where('wallet_id', $account->wallet()->value('id'))->last();

        if (blank($standingCharge)) {
            return false;
        }

        return abs($standingCharge->amount_micros) > $standingCharge->refundedMicros();
    }

    /** Its request goes out again, so a confirmation that the first one never reached X no longer covers it. */
    private function markResent(WalletTransaction $charge): WalletTransaction
    {
        if (blank($charge->settled_at)) {
            $charge->update(['meta' => [...($charge->meta ?? []), WalletTransaction::RESENT => true]]);
        }

        return $charge;
    }

    /** Someone checked on X that the create under this key never went out. */
    public function markConfirmedMissing(Account $account, string $idempotencyKey): void
    {
        $wallet = $account->wallet()->first();

        if (! WalletBilling::applies() || blank($wallet)) {
            return;
        }

        DB::transaction(function () use ($wallet, $idempotencyKey): void {
            Wallet::query()->lockForUpdate()->findOrFail($wallet->id);

            $this->chargesFor($idempotencyKey, forUpdate: true)
                ->where('wallet_id', $wallet->id)
                ->whereNull('settled_at')
                ->each(fn (WalletTransaction $charge) => $charge->update(['meta' => [...($charge->meta ?? []), WalletTransaction::CONFIRMED_MISSING => true]]));
        }, attempts: WalletBilling::DEADLOCK_ATTEMPTS);
    }

    /**
     * @return Collection<int, WalletTransaction>
     */
    private function chargesFor(string $idempotencyKey, bool $forUpdate): Collection
    {
        $charges = collect();

        do {
            $batch = WalletTransaction::query()
                ->where('type', WalletTransactionType::Charge)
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
