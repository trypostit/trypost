<?php

declare(strict_types=1);

namespace App\Jobs\Wallet;

use App\Actions\Wallet\CreditWalletTopUp;
use App\Actions\Wallet\FailWalletAutoTopUp;
use App\Actions\Wallet\ReverseWalletTopUp;
use App\Enums\Wallet\TransactionType;
use App\Models\Account;
use App\Models\User;
use App\Support\Wallet\Micros;
use App\Support\Wallet\TopUpPayment;
use App\Support\Wallet\WalletStripeMetadata;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Laravel\Cashier\Cashier;
use Stripe\Dispute as StripeDispute;
use Stripe\Event as StripeEvent;

class ProcessWalletStripeEvent implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 8;

    public int $timeout = 30;

    /**
     * @param  array<string, mixed>  $object
     */
    public function __construct(public string $type, public array $object) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 60, 300, 900, 3600];
    }

    public function handle(CreditWalletTopUp $creditTopUp, ReverseWalletTopUp $reverseTopUp, FailWalletAutoTopUp $failAutoTopUp): void
    {
        match ($this->type) {
            StripeEvent::TYPE_CHECKOUT_SESSION_COMPLETED => $this->creditCheckout($this->object, $creditTopUp),
            StripeEvent::TYPE_PAYMENT_INTENT_SUCCEEDED => $this->creditPaymentIntent($this->object, $creditTopUp),
            StripeEvent::TYPE_PAYMENT_INTENT_PAYMENT_FAILED => $this->failAutoTopUp($this->object, $failAutoTopUp),
            StripeEvent::TYPE_CHARGE_REFUNDED => $this->debitRefund($this->object, $reverseTopUp),
            StripeEvent::TYPE_CHARGE_REFUND_UPDATED => $this->restoreUndoneRefund($this->object, $reverseTopUp),
            StripeEvent::TYPE_CHARGE_DISPUTE_CLOSED => $this->debitLostDispute($this->object, $reverseTopUp),
        };
    }

    /**
     * @param  array<string, mixed>  $session
     */
    private function creditCheckout(array $session, CreditWalletTopUp $creditTopUp): void
    {
        if (! WalletStripeMetadata::isPaidAsQuoted($session)) {
            return;
        }

        $paymentIntent = Cashier::stripe()->paymentIntents->retrieve((string) data_get($session, 'payment_intent'));

        $this->credit(WalletStripeMetadata::of($session), $paymentIntent->id, $paymentIntent->payment_method, $creditTopUp);
    }

    /**
     * @param  array<string, mixed>  $paymentIntent
     */
    private function creditPaymentIntent(array $paymentIntent, CreditWalletTopUp $creditTopUp): void
    {
        if (! WalletStripeMetadata::isChargedAsQuoted($paymentIntent)) {
            return;
        }

        $this->credit(WalletStripeMetadata::of($paymentIntent), (string) data_get($paymentIntent, 'id'), data_get($paymentIntent, 'payment_method'), $creditTopUp);
    }

    /**
     * @param  array<string, mixed>  $paymentIntent
     */
    private function failAutoTopUp(array $paymentIntent, FailWalletAutoTopUp $failAutoTopUp): void
    {
        $metadata = WalletStripeMetadata::of($paymentIntent);
        $account = self::account($metadata);

        if (blank($account) || ! $account->wallet->exists) {
            return;
        }

        if (data_get($metadata, WalletStripeMetadata::TYPE) !== TransactionType::AutoTopUp->value) {
            return;
        }

        $failAutoTopUp->execute($account->wallet, (string) data_get($paymentIntent, 'id'));
    }

    /**
     * The event's refunded total may be older than a refund that failed since,
     * so the debit follows the charge as Stripe holds it now.
     *
     * @param  array<string, mixed>  $charge
     */
    private function debitRefund(array $charge, ReverseWalletTopUp $reverseTopUp): void
    {
        $current = Cashier::stripe()->charges->retrieve((string) data_get($charge, 'id'));
        $metadata = $current->metadata->toArray();
        $account = self::account($metadata);

        if (blank($account)) {
            return;
        }

        $reverseTopUp->forCardRefund(
            $account,
            (string) $current->payment_intent,
            self::topUpMicros($metadata),
            self::shareOfTopUpCents($metadata, $current->amount_refunded, $current->amount),
        );
    }

    /**
     * @param  array<string, mixed>  $refund
     */
    private function restoreUndoneRefund(array $refund, ReverseWalletTopUp $reverseTopUp): void
    {
        if (! WalletStripeMetadata::isUndoneRefund($refund)) {
            return;
        }

        $charge = Cashier::stripe()->charges->retrieve((string) data_get($refund, 'charge'));
        $metadata = $charge->metadata->toArray();
        $account = self::account($metadata);

        if (blank($account)) {
            return;
        }

        $reverseTopUp->restoreUndoneCardRefund(
            $account,
            (string) $charge->payment_intent,
            (string) data_get($refund, 'id'),
            self::shareOfTopUpCents($metadata, $charge->amount_refunded, $charge->amount),
        );
    }

    /**
     * @param  array<string, mixed>  $dispute
     */
    private function debitLostDispute(array $dispute, ReverseWalletTopUp $reverseTopUp): void
    {
        if (data_get($dispute, 'status') !== StripeDispute::STATUS_LOST) {
            return;
        }

        $paymentIntent = Cashier::stripe()->paymentIntents->retrieve((string) data_get($dispute, 'payment_intent'));
        $metadata = $paymentIntent->metadata->toArray();
        $account = self::account($metadata);

        if (blank($account)) {
            return;
        }

        $reverseTopUp->forLostDispute(
            $account,
            $paymentIntent->id,
            (string) data_get($dispute, 'id'),
            self::topUpMicros($metadata),
            self::shareOfTopUpCents($metadata, (int) data_get($dispute, 'amount'), $paymentIntent->amount),
        );
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function credit(array $metadata, string $paymentIntentId, ?string $paymentMethodId, CreditWalletTopUp $creditTopUp): void
    {
        $account = self::account($metadata);

        if (blank($account) || ! WalletStripeMetadata::isCreditedInDollars($metadata)) {
            return;
        }

        $creditTopUp->execute(
            $account,
            $paymentIntentId,
            self::topUpMicros($metadata),
            TransactionType::from((string) data_get($metadata, WalletStripeMetadata::TYPE)),
            User::query()->whereKey(data_get($metadata, WalletStripeMetadata::ACTOR_ID))->value('id'),
            $paymentMethodId,
            TopUpPayment::fromMetadata($metadata),
        );
    }

    /**
     * A refund or a dispute is in the currency the customer paid, so the
     * debit is the same share of the dollars the top-up credited.
     *
     * @param  array<string, mixed>  $metadata
     */
    private static function shareOfTopUpCents(array $metadata, int $reversedMinorUnits, int $chargedMinorUnits): int
    {
        $topUpCents = Micros::toCents(self::topUpMicros($metadata));

        if ($chargedMinorUnits <= 0) {
            return $topUpCents;
        }

        return intdiv($topUpCents * min($reversedMinorUnits, $chargedMinorUnits), $chargedMinorUnits);
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private static function topUpMicros(array $metadata): int
    {
        return (int) data_get($metadata, WalletStripeMetadata::AMOUNT_MICROS);
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private static function account(array $metadata): ?Account
    {
        if (! WalletStripeMetadata::isWallet($metadata)) {
            return null;
        }

        return Account::query()->find(data_get($metadata, WalletStripeMetadata::ACCOUNT_ID));
    }
}
