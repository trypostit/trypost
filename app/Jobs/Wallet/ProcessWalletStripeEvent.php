<?php

declare(strict_types=1);

namespace App\Jobs\Wallet;

use App\Actions\Wallet\CreditWalletTopUp;
use App\Actions\Wallet\FailWalletAutoTopUp;
use App\Actions\Wallet\ReverseWalletTopUp;
use App\Models\Account;
use App\Support\Wallet\WalletStripeMetadata;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Laravel\Cashier\Cashier;
use Stripe\Event as StripeEvent;

class ProcessWalletStripeEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 8;

    public int $timeout = 30;

    /**
     * @param  array<string, mixed>  $object
     */
    public function __construct(public string $type, public array $object)
    {
        $this->onQueue('wallet');
    }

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
        $paymentIntent = Cashier::stripe()->paymentIntents->retrieve((string) data_get($session, 'payment_intent'));

        $creditTopUp->forStripePayment(WalletStripeMetadata::of($session), $paymentIntent->id, $paymentIntent->payment_method);
    }

    /**
     * @param  array<string, mixed>  $paymentIntent
     */
    private function creditPaymentIntent(array $paymentIntent, CreditWalletTopUp $creditTopUp): void
    {
        $creditTopUp->forStripePayment(WalletStripeMetadata::of($paymentIntent), (string) data_get($paymentIntent, 'id'), data_get($paymentIntent, 'payment_method'));
    }

    /**
     * @param  array<string, mixed>  $paymentIntent
     */
    private function failAutoTopUp(array $paymentIntent, FailWalletAutoTopUp $failAutoTopUp): void
    {
        $account = Account::query()->find(data_get(WalletStripeMetadata::of($paymentIntent), WalletStripeMetadata::ACCOUNT_ID));

        if (blank($account)) {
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

        $reverseTopUp->forCardRefundEvent($current->metadata->toArray(), (string) $current->payment_intent, $current->amount_refunded, $current->amount);
    }

    /**
     * @param  array<string, mixed>  $refund
     */
    private function restoreUndoneRefund(array $refund, ReverseWalletTopUp $reverseTopUp): void
    {
        $charge = Cashier::stripe()->charges->retrieve((string) data_get($refund, 'charge'));

        $reverseTopUp->restoreUndoneCardRefundEvent($charge->metadata->toArray(), (string) $charge->payment_intent, (string) data_get($refund, 'id'), $charge->amount_refunded, $charge->amount);
    }

    /**
     * @param  array<string, mixed>  $dispute
     */
    private function debitLostDispute(array $dispute, ReverseWalletTopUp $reverseTopUp): void
    {
        $paymentIntent = Cashier::stripe()->paymentIntents->retrieve((string) data_get($dispute, 'payment_intent'));

        $reverseTopUp->forLostDisputeEvent($paymentIntent->metadata->toArray(), $paymentIntent->id, (string) data_get($dispute, 'id'), (int) data_get($dispute, 'amount'), $paymentIntent->amount);
    }
}
