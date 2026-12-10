<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Enums\Wallet\WalletTransactionType;
use App\Jobs\Wallet\ProcessWalletStripeEvent;
use App\Support\Wallet\WalletStripeMetadata;
use Illuminate\Support\Arr;
use Laravel\Cashier\Events\WebhookReceived;
use Stripe\Dispute as StripeDispute;
use Stripe\Event as StripeEvent;

class StripeWalletListener
{
    private const array FIELDS = ['id', 'charge', 'payment_intent', 'payment_method', 'metadata', 'currency', 'payment_status', 'status', 'amount', 'amount_refunded'];

    /**
     * @return list<string>
     */
    public static function events(): array
    {
        return [
            StripeEvent::TYPE_CHECKOUT_SESSION_COMPLETED,
            StripeEvent::TYPE_PAYMENT_INTENT_SUCCEEDED,
            StripeEvent::TYPE_PAYMENT_INTENT_PAYMENT_FAILED,
            StripeEvent::TYPE_CHARGE_REFUNDED,
            StripeEvent::TYPE_CHARGE_REFUND_UPDATED,
            StripeEvent::TYPE_CHARGE_DISPUTE_CLOSED,
        ];
    }

    /**
     * A dispatch that fails is not caught: the webhook answers 500 and Stripe
     * sends it again, so a paid top-up is never lost to a queue outage.
     */
    public function handle(WebhookReceived $event): void
    {
        $type = (string) data_get($event->payload, 'type');

        if (! collect(self::events())->contains($type)) {
            return;
        }

        $object = $this->readObject($event->payload);

        if (! $this->concernsWallet($type, $object)) {
            return;
        }

        ProcessWalletStripeEvent::dispatch($type, $object);
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function readObject(array $payload): array
    {
        $object = (array) data_get($payload, 'data.object', []);

        return [
            ...Arr::only($object, self::FIELDS),
            'source_currency' => data_get($object, 'currency_conversion.source_currency'),
        ];
    }

    /**
     * A dispute or a refund carries no metadata of its payment, so a lost
     * dispute or a refund that did not go through goes to the job, which reads
     * its payment to tell a top-up from a subscription.
     *
     * @param  array<string, mixed>  $object
     */
    private function concernsWallet(string $type, array $object): bool
    {
        $metadata = (array) data_get($object, 'metadata', []);

        return match ($type) {
            StripeEvent::TYPE_CHECKOUT_SESSION_COMPLETED => WalletStripeMetadata::isWallet($metadata) && ProcessWalletStripeEvent::isPaidInDollars($object),
            StripeEvent::TYPE_PAYMENT_INTENT_SUCCEEDED, StripeEvent::TYPE_CHARGE_REFUNDED => WalletStripeMetadata::isWallet($metadata),
            StripeEvent::TYPE_PAYMENT_INTENT_PAYMENT_FAILED => data_get($metadata, WalletStripeMetadata::TYPE) === WalletTransactionType::AutoTopUp->value,
            StripeEvent::TYPE_CHARGE_REFUND_UPDATED => ProcessWalletStripeEvent::isUndoneRefund($object),
            StripeEvent::TYPE_CHARGE_DISPUTE_CLOSED => data_get($object, 'status') === StripeDispute::STATUS_LOST && filled(data_get($object, 'payment_intent')),
        };
    }
}
