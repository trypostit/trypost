<?php

declare(strict_types=1);

namespace App\Jobs\Wallet;

use App\Actions\Wallet\CreditWalletTopUp;
use App\Actions\Wallet\DebitWalletRefund;
use App\Actions\Wallet\FailWalletAutoTopUp;
use App\Enums\Wallet\WalletTransactionType;
use App\Models\Account;
use App\Models\User;
use App\Support\Wallet\Micros;
use App\Support\Wallet\TopUpCharge;
use App\Support\Wallet\WalletStripeMetadata;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Laravel\Cashier\Cashier;
use Stripe\Dispute as StripeDispute;
use Stripe\Event as StripeEvent;
use Stripe\Refund as StripeRefund;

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

    public function handle(CreditWalletTopUp $creditTopUp, DebitWalletRefund $debitRefund, FailWalletAutoTopUp $failAutoTopUp): void
    {
        match ($this->type) {
            StripeEvent::TYPE_CHECKOUT_SESSION_COMPLETED => $this->creditCheckout($this->object, $creditTopUp),
            StripeEvent::TYPE_PAYMENT_INTENT_SUCCEEDED => $this->creditPaymentIntent($this->object, $creditTopUp),
            StripeEvent::TYPE_PAYMENT_INTENT_PAYMENT_FAILED => $this->failAutoTopUp($this->object, $failAutoTopUp),
            StripeEvent::TYPE_CHARGE_REFUNDED => $this->debitRefund($this->object, $debitRefund),
            StripeEvent::TYPE_CHARGE_REFUND_UPDATED => $this->restoreUndoneRefund($this->object, $debitRefund),
            StripeEvent::TYPE_CHARGE_DISPUTE_CLOSED => $this->debitLostDispute($this->object, $debitRefund),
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

        $this->credit(self::metadataOf($session), $paymentIntent->id, $paymentIntent->payment_method, $creditTopUp);
    }

    /**
     * @param  array<string, mixed>  $paymentIntent
     */
    private function creditPaymentIntent(array $paymentIntent, CreditWalletTopUp $creditTopUp): void
    {
        if (! WalletStripeMetadata::isChargedAsQuoted($paymentIntent)) {
            return;
        }

        $this->credit(self::metadataOf($paymentIntent), (string) data_get($paymentIntent, 'id'), data_get($paymentIntent, 'payment_method'), $creditTopUp);
    }

    /**
     * @param  array<string, mixed>  $paymentIntent
     */
    private function failAutoTopUp(array $paymentIntent, FailWalletAutoTopUp $failAutoTopUp): void
    {
        $metadata = self::metadataOf($paymentIntent);
        $account = self::account($metadata);

        if (blank($account) || ! $account->wallet->exists) {
            return;
        }

        if (data_get($metadata, WalletStripeMetadata::TYPE) !== WalletTransactionType::AutoTopUp->value) {
            return;
        }

        $failAutoTopUp->execute($account->wallet, (string) data_get($paymentIntent, 'id'));
    }

    /**
     * @param  array<string, mixed>  $charge
     */
    private function debitRefund(array $charge, DebitWalletRefund $debitRefund): void
    {
        $metadata = self::metadataOf($charge);
        $account = self::account($metadata);

        if (blank($account)) {
            return;
        }

        $debitRefund->execute(
            $account,
            (string) data_get($charge, 'payment_intent'),
            self::shareOfTopUpCents($metadata, (int) data_get($charge, 'amount_refunded'), (int) data_get($charge, 'amount')),
        );
    }

    /**
     * @param  array<string, mixed>  $refund
     */
    private function restoreUndoneRefund(array $refund, DebitWalletRefund $debitRefund): void
    {
        if (! self::isUndoneRefund($refund)) {
            return;
        }

        $charge = Cashier::stripe()->charges->retrieve((string) data_get($refund, 'charge'));
        $metadata = $charge->metadata->toArray();
        $account = self::account($metadata);

        if (blank($account)) {
            return;
        }

        $debitRefund->restoreUndone(
            $account,
            (string) $charge->payment_intent,
            (string) data_get($refund, 'id'),
            self::shareOfTopUpCents($metadata, $charge->amount_refunded, $charge->amount),
        );
    }

    /**
     * @param  array<string, mixed>  $refund
     */
    public static function isUndoneRefund(array $refund): bool
    {
        return in_array(data_get($refund, 'status'), [StripeRefund::STATUS_FAILED, StripeRefund::STATUS_CANCELED], true)
            && filled(data_get($refund, 'charge'));
    }

    /**
     * @param  array<string, mixed>  $dispute
     */
    private function debitLostDispute(array $dispute, DebitWalletRefund $debitRefund): void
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

        $debitRefund->forLostDispute(
            $account,
            $paymentIntent->id,
            (string) data_get($dispute, 'id'),
            self::shareOfTopUpCents($metadata, (int) data_get($dispute, 'amount'), $paymentIntent->amount),
        );
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function credit(array $metadata, string $paymentIntentId, ?string $paymentMethodId, CreditWalletTopUp $creditTopUp): void
    {
        $account = self::account($metadata);

        if (blank($account) || ! WalletStripeMetadata::isDollars($metadata)) {
            return;
        }

        $creditTopUp->execute(
            $account,
            $paymentIntentId,
            (int) data_get($metadata, WalletStripeMetadata::AMOUNT_MICROS),
            WalletTransactionType::from((string) data_get($metadata, WalletStripeMetadata::TYPE)),
            User::query()->whereKey(data_get($metadata, WalletStripeMetadata::ACTOR_ID))->value('id'),
            $paymentMethodId,
            TopUpCharge::fromMetadata($metadata),
        );
    }

    /**
     * A refund or a dispute is in the currency the customer paid, so the
     * debit is the same share of the dollars the top-up credited.
     *
     * @param  array<string, mixed>  $metadata
     */
    private static function shareOfTopUpCents(array $metadata, int $amount, int $charged): int
    {
        $topUpCents = Micros::toCents((int) data_get($metadata, WalletStripeMetadata::AMOUNT_MICROS));

        if ($charged <= 0) {
            return $topUpCents;
        }

        return intdiv($topUpCents * min($amount, $charged), $charged);
    }

    /**
     * @param  array<string, mixed>  $object
     * @return array<string, mixed>
     */
    private static function metadataOf(array $object): array
    {
        return (array) data_get($object, 'metadata', []);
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
