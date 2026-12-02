<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Jobs\Billing\SyncInvoice;
use App\Jobs\Billing\SyncRefundedInvoice;
use Illuminate\Support\Facades\Log;
use Laravel\Cashier\Events\WebhookReceived;
use Stripe\Event as StripeEvent;
use Throwable;

/**
 * Keeps `invoices` in step with Stripe. Every event only names the invoice:
 * the job reads it again from Stripe, so events arriving out of order or twice
 * always end on Stripe's current state.
 */
class StripeInvoiceListener
{
    private const array INVOICE_EVENTS = [
        StripeEvent::TYPE_INVOICE_CREATED,
        StripeEvent::TYPE_INVOICE_DELETED,
        StripeEvent::TYPE_INVOICE_FINALIZED,
        StripeEvent::TYPE_INVOICE_MARKED_UNCOLLECTIBLE,
        StripeEvent::TYPE_INVOICE_PAID,
        StripeEvent::TYPE_INVOICE_UPDATED,
        StripeEvent::TYPE_INVOICE_VOIDED,
    ];

    private const array REFUND_EVENTS = [
        StripeEvent::TYPE_CHARGE_REFUNDED,
        StripeEvent::TYPE_CHARGE_REFUND_UPDATED,
    ];

    /**
     * @return list<string>
     */
    public static function events(): array
    {
        return [...self::INVOICE_EVENTS, ...self::REFUND_EVENTS];
    }

    public function handle(WebhookReceived $event): void
    {
        try {
            $type = data_get($event->payload, 'type');

            if (collect(self::INVOICE_EVENTS)->contains($type)) {
                SyncInvoice::dispatch(data_get($event->payload, 'data.object.id'));

                return;
            }

            if (! collect(self::REFUND_EVENTS)->contains($type)) {
                return;
            }

            $paymentIntentId = data_get($event->payload, 'data.object.payment_intent');

            if (filled($paymentIntentId)) {
                SyncRefundedInvoice::dispatch($paymentIntentId);
            }
        } catch (Throwable $e) {
            Log::error("Stripe invoice sync error: {$e->getMessage()}", [
                'exception' => $e,
                'payload' => $event->payload,
            ]);
        }
    }
}
