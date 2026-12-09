<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Enums\Wallet\WalletTransactionType;
use App\Jobs\PostHog\TrackWalletToppedUp;
use App\Mail\WalletToppedUp;
use App\Models\Account;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\PostHogService;
use App\Support\Wallet\WalletBilling;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class CreditWalletTopUp
{
    public function __construct(private RecordWalletEntry $recordEntry) {}

    public function execute(Account $account, string $paymentIntentId, int $amountMicros, WalletTransactionType $type, ?string $actorId, ?string $paymentMethodId): ?WalletTransaction
    {
        $walletId = $account->walletOrCreate()->id;

        $transaction = DB::transaction(function () use ($walletId, $paymentIntentId, $amountMicros, $type, $actorId, $paymentMethodId): ?WalletTransaction {
            $wallet = Wallet::query()->lockForUpdate()->findOrFail($walletId);

            if ($wallet->transactions()->where('stripe_payment_intent_id', $paymentIntentId)->exists()) {
                return null;
            }

            $transaction = $this->recordEntry->execute($wallet, $type, $amountMicros, [
                'stripe_payment_intent_id' => $paymentIntentId,
                'actor_id' => $actorId,
            ]);

            $wallet->forceFill([
                'auto_top_up_payment_method_id' => $paymentMethodId ?? $wallet->auto_top_up_payment_method_id,
                'low_balance_notified_at' => null,
            ]);

            if ($type === WalletTransactionType::AutoTopUp && $wallet->auto_top_up_pending_intent_id === $paymentIntentId) {
                $wallet->forceFill(['auto_top_up_pending_intent_id' => null, 'auto_top_up_pending_at' => null]);
            }

            $wallet->save();

            return $transaction;
        }, attempts: WalletBilling::DEADLOCK_ATTEMPTS);

        if (blank($transaction)) {
            return null;
        }

        $this->notify($account, $transaction);

        return $transaction;
    }

    private function notify(Account $account, WalletTransaction $transaction): void
    {
        if ($transaction->type === WalletTransactionType::TopUp && filled($account->owner)) {
            Mail::to($account->owner)->send(new WalletToppedUp($transaction->wallet, $transaction->amount_micros));
        }

        $distinctId = $transaction->actor_id ?? $account->owner_id;

        rescue(function () use ($account, $transaction, $distinctId): void {
            TrackWalletToppedUp::dispatchIf(
                PostHogService::isEnabled() && filled($distinctId),
                (string) $distinctId,
                (string) $account->id,
                $transaction->amount_micros,
                $transaction->type,
            );
        });
    }
}
