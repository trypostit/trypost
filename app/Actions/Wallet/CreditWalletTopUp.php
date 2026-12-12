<?php

declare(strict_types=1);

namespace App\Actions\Wallet;

use App\Dto\Wallet\TopUpPayment;
use App\Enums\PostHog\WalletEvent;
use App\Enums\Wallet\TransactionType;
use App\Jobs\PostHog\CaptureAccountEvent;
use App\Jobs\Wallet\IssueWalletTopUpInvoice;
use App\Mail\WalletAutoToppedUp;
use App\Mail\WalletToppedUp;
use App\Models\Account;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\PostHogService;
use App\Support\Wallet\Micros;
use App\Support\Wallet\WalletBilling;
use App\Support\Wallet\WalletStripeMetadata;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Laravel\Cashier\Cashier;

class CreditWalletTopUp
{
    public function __construct(private RecordWalletEntry $recordWalletEntry) {}

    /**
     * @param  array<string, mixed>  $metadata
     */
    public function forStripePayment(array $metadata, string $paymentIntentId, ?string $paymentMethodId): ?WalletTransaction
    {
        if (! WalletStripeMetadata::isWallet($metadata) || ! WalletStripeMetadata::isCreditedInDollars($metadata)) {
            return null;
        }

        $account = Account::query()->find(data_get($metadata, WalletStripeMetadata::ACCOUNT_ID));

        if (blank($account)) {
            return null;
        }

        return $this->execute(
            $account,
            $paymentIntentId,
            (int) data_get($metadata, WalletStripeMetadata::AMOUNT_MICROS),
            TransactionType::from((string) data_get($metadata, WalletStripeMetadata::TYPE)),
            User::query()->whereKey(data_get($metadata, WalletStripeMetadata::ACTOR_ID))->value('id'),
            $paymentMethodId,
            TopUpPayment::fromMetadata($metadata),
        );
    }

    public function execute(Account $account, string $paymentIntentId, int $amountMicros, TransactionType $type, ?string $actorId, ?string $paymentMethodId, TopUpPayment $payment): ?WalletTransaction
    {
        $walletId = $account->wallet->id;

        return DB::transaction(function () use ($account, $walletId, $paymentIntentId, $amountMicros, $type, $actorId, $paymentMethodId, $payment): ?WalletTransaction {
            $wallet = Wallet::query()->lockForUpdate()->findOrFail($walletId);

            if ($wallet->transactions()->where('stripe_payment_intent_id', $paymentIntentId)->exists()) {
                return null;
            }

            $transaction = $this->recordWalletEntry->execute($wallet, $type, $amountMicros, [
                'stripe_payment_intent_id' => $paymentIntentId,
                'actor_id' => $actorId,
                'meta' => ['payment' => $payment->toArray()],
            ]);

            $wallet->fill(['low_balance_notified_at' => null]);

            if (filled($paymentMethodId)) {
                $wallet->fill(['auto_top_up_payment_method_id' => $paymentMethodId, 'auto_top_up_currency' => $payment->currency]);
            }

            if ($type === TransactionType::AutoTopUp && $wallet->auto_top_up_pending_payment_intent_id === $paymentIntentId) {
                $wallet->fill(Wallet::NO_PENDING_AUTO_TOP_UP);
            }

            $wallet->save();

            DB::afterCommit(fn () => $this->notify($account, $transaction, $paymentMethodId));

            return $transaction;
        }, attempts: WalletBilling::DEADLOCK_ATTEMPTS);
    }

    private function notify(Account $account, WalletTransaction $transaction, ?string $paymentMethodId): void
    {
        rescue(function () use ($account, $transaction): void {
            IssueWalletTopUpInvoice::dispatch($account, (string) $transaction->stripe_payment_intent_id);
        });

        $this->email($account, $transaction, $paymentMethodId);

        $distinctId = $transaction->actor_id ?? $account->owner_id;

        rescue(function () use ($account, $transaction, $distinctId): void {
            CaptureAccountEvent::dispatchIf(
                PostHogService::isEnabled() && filled($distinctId),
                (string) $distinctId,
                (string) $account->id,
                WalletEvent::ToppedUp,
                ['amount_usd' => Micros::toWholeDollars($transaction->amount_micros), 'type' => $transaction->type->value],
            );
        });
    }

    private function email(Account $account, WalletTransaction $transaction, ?string $paymentMethodId): void
    {
        if (blank($account->owner)) {
            return;
        }

        $mail = $this->mailFor($transaction, $paymentMethodId);

        if (blank($mail)) {
            return;
        }

        Mail::to($account->owner)->send($mail);
    }

    private function mailFor(WalletTransaction $transaction, ?string $paymentMethodId): ?Mailable
    {
        $wallet = $transaction->wallet;

        return match ($transaction->type) {
            TransactionType::TopUp => new WalletToppedUp($transaction->amount_micros, $transaction->balance_after_micros),
            TransactionType::AutoTopUp => new WalletAutoToppedUp(
                $transaction->amount_micros,
                $this->cardLast4($paymentMethodId),
                $wallet->autoTopUpMonthTotalMicros(),
                $transaction->balance_after_micros,
                $wallet->auto_top_up_monthly_limit_micros,
            ),
            TransactionType::Charge,
            TransactionType::Refund,
            TransactionType::Adjustment => null,
        };
    }

    private function cardLast4(?string $paymentMethodId): string
    {
        if (blank($paymentMethodId)) {
            return '';
        }

        return (string) rescue(fn () => Cashier::stripe()->paymentMethods->retrieve($paymentMethodId)->card?->last4, '', report: false);
    }
}
