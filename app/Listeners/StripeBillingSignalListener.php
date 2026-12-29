<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Jobs\PostHog\AbstractTrackStripeEvent;
use App\Jobs\PostHog\TrackCheckoutExpired;
use App\Jobs\PostHog\TrackInvoicePaymentFailed;
use App\Jobs\PostHog\TrackInvoiceUpcoming;
use App\Services\PostHogService;
use App\Support\Wallet\WalletStripeMetadata;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Laravel\Cashier\Cashier;
use Laravel\Cashier\Events\WebhookReceived;
use Stripe\Checkout\Session as StripeCheckoutSession;
use Stripe\Event as StripeEvent;

class StripeBillingSignalListener
{
    /**
     * @var array<string, class-string<AbstractTrackStripeEvent>>
     */
    public const JOBS = [
        StripeEvent::TYPE_CHECKOUT_SESSION_EXPIRED => TrackCheckoutExpired::class,
        StripeEvent::TYPE_INVOICE_PAYMENT_FAILED => TrackInvoicePaymentFailed::class,
        StripeEvent::TYPE_INVOICE_UPCOMING => TrackInvoiceUpcoming::class,
    ];

    public function handle(WebhookReceived $event): void
    {
        rescue(fn () => $this->track($event->payload));
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function track(array $payload): void
    {
        $type = data_get($payload, 'type');
        $object = (array) data_get($payload, 'data.object');
        $job = Arr::get(self::JOBS, $type);

        if (blank($job) || ! PostHogService::shouldTrack() || ! $this->concernsSubscription($type, $object)) {
            return;
        }

        if ($this->alreadyProcessed(data_get($payload, 'id'))) {
            return;
        }

        $account = Cashier::findBillable(data_get($object, 'customer'));

        $job::dispatchIf(filled($account), (string) $account?->id, $payload);
    }

    /**
     * @param  array<string, mixed>  $object
     */
    private function concernsSubscription(string $type, array $object): bool
    {
        return match ($type) {
            StripeEvent::TYPE_CHECKOUT_SESSION_EXPIRED => data_get($object, 'mode') === StripeCheckoutSession::MODE_SUBSCRIPTION,
            StripeEvent::TYPE_INVOICE_PAYMENT_FAILED => ! WalletStripeMetadata::isWallet(WalletStripeMetadata::fromObject($object)),
            StripeEvent::TYPE_INVOICE_UPCOMING => true,
        };
    }

    private function alreadyProcessed(?string $eventId): bool
    {
        if (blank($eventId)) {
            return false;
        }

        return ! Cache::add("stripe_billing_signal:{$eventId}", true, now()->addDay());
    }
}
