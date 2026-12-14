<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Enums\Wallet\TransactionType;
use App\Models\Account;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\Wallet\Micros;
use App\Support\Wallet\WalletLock;
use App\Support\Wallet\WalletStripeMetadata;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ReverseWalletTopUp
{
    private const string REFUND_KEY = 'card-refund:';

    private const string UNDONE_REFUND_KEY = 'card-refund-undone:';

    private const string DISPUTE_KEY = 'card-dispute:';

    public function __construct(private RecordWalletEntry $recordWalletEntry) {}

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function forCardRefundEvent(array $metadata, string $paymentIntentId, int $refundedCents, int $chargedCents): ?WalletTransaction
    {
        $account = WalletStripeMetadata::account($metadata);

        if (blank($account)) {
            return null;
        }

        return $this->forCardRefund($account, $paymentIntentId, WalletStripeMetadata::amountMicros($metadata), $this->shareOfTopUpCents($metadata, $refundedCents, $chargedCents));
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function restoreUndoneCardRefundEvent(array $metadata, string $paymentIntentId, string $refundId, int $refundedCents, int $chargedCents): ?WalletTransaction
    {
        $account = WalletStripeMetadata::account($metadata);

        if (blank($account)) {
            return null;
        }

        return $this->restoreUndoneCardRefund($account, $paymentIntentId, $refundId, $this->shareOfTopUpCents($metadata, $refundedCents, $chargedCents));
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function forLostDisputeEvent(array $metadata, string $paymentIntentId, string $disputeId, int $disputedCents, int $chargedCents): ?WalletTransaction
    {
        $account = WalletStripeMetadata::account($metadata);

        if (blank($account)) {
            return null;
        }

        return $this->forLostDispute($account, $paymentIntentId, $disputeId, WalletStripeMetadata::amountMicros($metadata), $this->shareOfTopUpCents($metadata, $disputedCents, $chargedCents));
    }

    /**
     * Stripe reports a charge's refunds as the running total, so the debit is
     * what that total adds to what this payment already took back: events
     * that repeat or arrive out of order debit nothing.
     */
    public function forCardRefund(Account $account, string $paymentIntentId, int $topUpMicros, int $refundedTopUpCents): ?WalletTransaction
    {
        return WalletLock::run($account->wallet->id, function (Wallet $wallet) use ($paymentIntentId, $topUpMicros, $refundedTopUpCents): ?WalletTransaction {
            $wantedMicros = Micros::fromCents($refundedTopUpCents) - $this->refundedMicros($wallet, $paymentIntentId);
            $key = self::REFUND_KEY."{$paymentIntentId}:{$refundedTopUpCents}";
            $attempt = $this->restoredCount($wallet, $paymentIntentId) + 1;

            return $this->debit($wallet, $paymentIntentId, $topUpMicros, $wantedMicros, $key, $attempt);
        });
    }

    /**
     * A refund that failed or was canceled lowers the charge's running total
     * again, so the wallet gets back what its refunds took above that total.
     */
    public function restoreUndoneCardRefund(Account $account, string $paymentIntentId, string $refundId, int $refundedTopUpCents): ?WalletTransaction
    {
        $key = self::UNDONE_REFUND_KEY.$refundId;

        return WalletLock::run($account->wallet->id, function (Wallet $wallet) use ($paymentIntentId, $refundedTopUpCents, $key): ?WalletTransaction {
            $excessMicros = $this->refundedMicros($wallet, $paymentIntentId) - Micros::fromCents($refundedTopUpCents);

            if ($excessMicros <= 0 || $wallet->transactions()->where('idempotency_key', $key)->exists()) {
                return null;
            }

            return $this->recordWalletEntry->execute($wallet, TransactionType::Adjustment, $excessMicros, [
                'idempotency_key' => $key,
                'reversed_payment_intent_id' => $paymentIntentId,
            ]);
        });
    }

    public function forLostDispute(Account $account, string $paymentIntentId, string $disputeId, int $topUpMicros, int $disputedTopUpCents): ?WalletTransaction
    {
        $key = self::DISPUTE_KEY.$disputeId;

        return WalletLock::run($account->wallet->id, function (Wallet $wallet) use ($paymentIntentId, $topUpMicros, $disputedTopUpCents, $key): ?WalletTransaction {
            if ($wallet->transactions()->where('idempotency_key', $key)->exists()) {
                return null;
            }

            $wallet->stopAutoTopUp();

            return $this->debit($wallet, $paymentIntentId, $topUpMicros, Micros::fromCents($disputedTopUpCents), $key);
        });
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
        return $this->reversals($wallet, $paymentIntentId)->whereLike('idempotency_key', self::UNDONE_REFUND_KEY.'%')->count();
    }

    private function refundedMicros(Wallet $wallet, string $paymentIntentId): int
    {
        return -1 * (int) $this->reversals($wallet, $paymentIntentId)->whereNotLike('idempotency_key', self::DISPUTE_KEY.'%')->sum('amount_micros');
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
