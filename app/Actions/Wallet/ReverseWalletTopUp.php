<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Enums\Wallet\TransactionType;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\Wallet\ChargeKey;
use App\Support\Wallet\Micros;
use App\Support\Wallet\WalletLock;
use App\Support\Wallet\WalletStripeMetadata;
use Closure;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReverseWalletTopUp
{
    public function __construct(
        private RecordWalletEntry $recordWalletEntry,
        private FailWalletAutoTopUp $failWalletAutoTopUp,
    ) {}

    /**
     * Stripe reports a charge's refunds as the running total, so the debit is
     * what that total adds to what this payment already took back: events
     * that repeat or arrive out of order debit nothing.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function forCardRefund(array $metadata, string $paymentIntentId, int $refundedMinorUnits, int $chargedMinorUnits): ?WalletTransaction
    {
        $refundedTopUpCents = $this->shareOfTopUpCents($metadata, $refundedMinorUnits, $chargedMinorUnits);

        return $this->onWallet($metadata, function (Wallet $wallet) use ($metadata, $paymentIntentId, $refundedTopUpCents): ?WalletTransaction {
            $wantedMicros = Micros::fromCents($refundedTopUpCents) - $this->refundedMicros($wallet, $paymentIntentId);
            $attempt = $this->restoredCount($wallet, $paymentIntentId) + 1;

            return $this->debit($wallet, $paymentIntentId, WalletStripeMetadata::amountMicros($metadata), $wantedMicros, ChargeKey::forCardRefund($paymentIntentId, $refundedTopUpCents), $attempt);
        });
    }

    /**
     * A refund that failed or was canceled lowers the charge's running total
     * again, so the wallet gets back what its refunds took above that total.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function restoreUndoneCardRefund(array $metadata, string $paymentIntentId, string $refundId, int $refundedMinorUnits, int $chargedMinorUnits): ?WalletTransaction
    {
        $refundedTopUpCents = $this->shareOfTopUpCents($metadata, $refundedMinorUnits, $chargedMinorUnits);
        $key = ChargeKey::forUndoneCardRefund($refundId);

        return $this->onWallet($metadata, function (Wallet $wallet) use ($paymentIntentId, $refundedTopUpCents, $key): ?WalletTransaction {
            $excessMicros = $this->refundedMicros($wallet, $paymentIntentId) - Micros::fromCents($refundedTopUpCents);

            if ($excessMicros <= 0) {
                return null;
            }

            if ($wallet->transactions()->where('idempotency_key', $key)->exists()) {
                return null;
            }

            return $this->recordWalletEntry->execute($wallet, TransactionType::Adjustment, $excessMicros, [
                'idempotency_key' => $key,
                'reversed_payment_intent_id' => $paymentIntentId,
            ]);
        });
    }

    /**
     * The dispute is recorded even when nothing is left to debit, so a resent
     * event never turns auto top-up off again after the owner turned it on.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function forLostDispute(array $metadata, string $paymentIntentId, string $disputeId, int $disputedMinorUnits, int $chargedMinorUnits): ?WalletTransaction
    {
        $disputedTopUpCents = $this->shareOfTopUpCents($metadata, $disputedMinorUnits, $chargedMinorUnits);
        $key = ChargeKey::forLostDispute($disputeId);

        return $this->onWallet($metadata, function (Wallet $wallet) use ($metadata, $paymentIntentId, $disputedTopUpCents, $key): ?WalletTransaction {
            if ($wallet->transactions()->where('idempotency_key', $key)->exists()) {
                return null;
            }

            $this->failWalletAutoTopUp->turnOff($wallet);

            $debit = $this->debit($wallet, $paymentIntentId, WalletStripeMetadata::amountMicros($metadata), Micros::fromCents($disputedTopUpCents), $key);

            if (filled($debit)) {
                return $debit;
            }

            return $this->recordWalletEntry->withoutAutoTopUp($wallet, TransactionType::Adjustment, 0, [
                'idempotency_key' => $key,
                'reversed_payment_intent_id' => $paymentIntentId,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @param  Closure(Wallet): ?WalletTransaction  $reverse
     */
    private function onWallet(array $metadata, Closure $reverse): ?WalletTransaction
    {
        $wallet = WalletStripeMetadata::wallet($metadata);

        if (blank($wallet)) {
            return null;
        }

        return WalletLock::run($wallet->id, $reverse);
    }

    private function debit(Wallet $wallet, string $paymentIntentId, int $topUpMicros, int $wantedMicros, string $key, int $attempt = 1): ?WalletTransaction
    {
        $debitMicros = min($wantedMicros, $topUpMicros - $this->reversedMicros($wallet, $paymentIntentId));

        if ($debitMicros <= 0) {
            return null;
        }

        return $this->recordWalletEntry->withoutAutoTopUp($wallet, TransactionType::Adjustment, -$debitMicros, [
            'idempotency_key' => $key,
            'attempt' => $attempt,
            'reversed_payment_intent_id' => $paymentIntentId,
        ]);
    }

    /**
     * @return HasMany<WalletTransaction, Wallet>
     */
    private function reversals(Wallet $wallet, string $paymentIntentId): HasMany
    {
        return $wallet->transactions()->where('reversed_payment_intent_id', $paymentIntentId);
    }

    private function restoredCount(Wallet $wallet, string $paymentIntentId): int
    {
        return $this->reversals($wallet, $paymentIntentId)->where('amount_micros', '>', 0)->count();
    }

    private function refundedMicros(Wallet $wallet, string $paymentIntentId): int
    {
        return -1 * (int) $this->reversals($wallet, $paymentIntentId)->whereNotLike('idempotency_key', ChargeKey::LOST_DISPUTE_PREFIX.'%')->sum('amount_micros');
    }

    private function reversedMicros(Wallet $wallet, string $paymentIntentId): int
    {
        return -1 * (int) $this->reversals($wallet, $paymentIntentId)->sum('amount_micros');
    }

    /**
     * A refund or a dispute is in the currency the customer paid, so the
     * debit is the same share of the dollars the top-up credited.
     *
     * @param  array<string, mixed>  $metadata
     */
    private function shareOfTopUpCents(array $metadata, int $reversedMinorUnits, int $chargedMinorUnits): int
    {
        $topUpCents = Micros::toCents(WalletStripeMetadata::amountMicros($metadata));

        if ($chargedMinorUnits <= 0) {
            return $topUpCents;
        }

        return intdiv($topUpCents * min($reversedMinorUnits, $chargedMinorUnits), $chargedMinorUnits);
    }
}
