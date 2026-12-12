<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Enums\Wallet\TransactionType;
use App\Jobs\Wallet\ProcessWalletStripeEvent;
use App\Support\Wallet\WalletStripeMetadata;
use Illuminate\Support\Arr;
use Laravel\Cashier\Events\WebhookReceived;
use Stripe\Dispute as StripeDispute;
use Stripe\Event as StripeEvent;

class StripeWalletListener
{
    private const array FIELDS = ['id', 'charge', 'payment_intent', 'payment_method', 'metadata', 'currency', 'payment_status', 'status', 'amount', 'amount_total', 'amount_refunded'];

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
        return Arr::only((array) data_get($payload, 'data.object', []), self::FIELDS);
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
        $metadata = WalletStripeMetadata::of($object);

        return match ($type) {
            StripeEvent::TYPE_CHECKOUT_SESSION_COMPLETED => WalletStripeMetadata::isWallet($metadata) && WalletStripeMetadata::isPaidAsQuoted($object),
            StripeEvent::TYPE_PAYMENT_INTENT_SUCCEEDED => WalletStripeMetadata::isWallet($metadata) && WalletStripeMetadata::isChargedAsQuoted($object),
            StripeEvent::TYPE_CHARGE_REFUNDED => WalletStripeMetadata::isWallet($metadata),
            StripeEvent::TYPE_PAYMENT_INTENT_PAYMENT_FAILED => data_get($metadata, WalletStripeMetadata::TYPE) === TransactionType::AutoTopUp->value,
            StripeEvent::TYPE_CHARGE_REFUND_UPDATED => WalletStripeMetadata::isUndoneRefund($object),
            StripeEvent::TYPE_CHARGE_DISPUTE_CLOSED => data_get($object, 'status') === StripeDispute::STATUS_LOST && filled(data_get($object, 'payment_intent')),
        };
    }
}
