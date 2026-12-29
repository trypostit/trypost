<?php

declare(strict_types=1);

namespace App\Jobs\Wallet;

use App\Actions\Wallet\CreditWalletTopUp;
use App\Actions\Wallet\FailWalletAutoTopUp;
use App\Actions\Wallet\ReverseWalletTopUp;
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
            StripeEvent::TYPE_CHECKOUT_SESSION_COMPLETED => $this->creditCheckout($creditTopUp),
            StripeEvent::TYPE_PAYMENT_INTENT_SUCCEEDED => $this->creditPaymentIntent($creditTopUp),
            StripeEvent::TYPE_PAYMENT_INTENT_PAYMENT_FAILED => $this->failAutoTopUp($failAutoTopUp),
            StripeEvent::TYPE_CHARGE_REFUNDED => $this->debitRefund($reverseTopUp),
            StripeEvent::TYPE_CHARGE_REFUND_UPDATED => $this->restoreUndoneRefund($reverseTopUp),
            StripeEvent::TYPE_CHARGE_DISPUTE_CLOSED => $this->debitLostDispute($reverseTopUp),
        };
    }

    private function creditCheckout(CreditWalletTopUp $creditTopUp): void
    {
        $paymentIntent = Cashier::stripe()->paymentIntents->retrieve((string) data_get($this->object, 'payment_intent'));

        $creditTopUp->forStripePayment(WalletStripeMetadata::fromObject($this->object), $paymentIntent->id, $paymentIntent->payment_method);
    }

    private function creditPaymentIntent(CreditWalletTopUp $creditTopUp): void
    {
        $creditTopUp->forStripePayment(WalletStripeMetadata::fromObject($this->object), (string) data_get($this->object, 'id'), data_get($this->object, 'payment_method'));
    }

    private function failAutoTopUp(FailWalletAutoTopUp $failAutoTopUp): void
    {
        $failAutoTopUp->forStripeEvent(WalletStripeMetadata::fromObject($this->object), (string) data_get($this->object, 'id'));
    }

    /**
     * The event's refunded total may be older than a refund that failed since,
     * so the debit follows the charge as Stripe holds it now.
     */
    private function debitRefund(ReverseWalletTopUp $reverseTopUp): void
    {
        $current = Cashier::stripe()->charges->retrieve((string) data_get($this->object, 'id'));

        $reverseTopUp->forCardRefund($current->metadata->toArray(), (string) $current->payment_intent, $current->amount_refunded, $current->amount);
    }

    private function restoreUndoneRefund(ReverseWalletTopUp $reverseTopUp): void
    {
        $charge = Cashier::stripe()->charges->retrieve((string) data_get($this->object, 'charge'));

        $reverseTopUp->restoreUndoneCardRefund($charge->metadata->toArray(), (string) $charge->payment_intent, (string) data_get($this->object, 'id'), $charge->amount_refunded, $charge->amount);
    }

    private function debitLostDispute(ReverseWalletTopUp $reverseTopUp): void
    {
        $paymentIntent = Cashier::stripe()->paymentIntents->retrieve((string) data_get($this->object, 'payment_intent'));

        $reverseTopUp->forLostDispute($paymentIntent->metadata->toArray(), $paymentIntent->id, (string) data_get($this->object, 'id'), (int) data_get($this->object, 'amount'), $paymentIntent->amount);
    }
}
