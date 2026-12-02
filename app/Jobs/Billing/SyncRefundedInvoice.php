<?php

declare(strict_types=1);

namespace App\Jobs\Billing;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Laravel\Cashier\Cashier;

/**
 * A refund names the payment it returns, not the invoice: the invoice is
 * found through its payments, and a payment that paid no invoice is ignored.
 */
class SyncRefundedInvoice implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    public int $timeout = 30;

    public function __construct(public string $paymentIntentId) {}

    public function handle(): void
    {
        $payments = Cashier::stripe()->invoicePayments->all([
            'payment' => ['type' => 'payment_intent', 'payment_intent' => $this->paymentIntentId],
            'limit' => 1,
        ]);

        $stripeInvoiceId = data_get($payments->toArray(), 'data.0.invoice');

        if (blank($stripeInvoiceId)) {
            return;
        }

        SyncInvoice::dispatch($stripeInvoiceId);
    }
}
