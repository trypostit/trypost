<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Enums\Wallet\WalletTransactionType;
use App\Jobs\Wallet\ProcessWalletStripeEvent;
use App\Support\Wallet\WalletStripeMetadata;
use Illuminate\Support\Facades\Log;
use Laravel\Cashier\Events\WebhookReceived;
use Stripe\Dispute as StripeDispute;
use Stripe\Event as StripeEvent;
use Throwable;

class StripeWalletListener
{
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
            StripeEvent::TYPE_CHARGE_DISPUTE_CLOSED,
        ];
    }

    public function handle(WebhookReceived $event): void
    {
        try {
            if ($this->concernsWallet($event->payload)) {
                ProcessWalletStripeEvent::dispatch($event->payload);
            }
        } catch (Throwable $e) {
            Log::error("Stripe wallet webhook error: {$e->getMessage()}", [
                'exception' => $e,
                'payload' => $event->payload,
            ]);
        }
    }

    /**
     * A dispute carries no metadata of its payment, so a lost one goes to the
     * job, which reads its PaymentIntent to tell a top-up from a subscription.
     *
     * @param  array<string, mixed>  $payload
     */
    private function concernsWallet(array $payload): bool
    {
        $type = data_get($payload, 'type');

        if (! collect(self::events())->contains($type)) {
            return false;
        }

        $object = (array) data_get($payload, 'data.object', []);
        $metadata = (array) data_get($object, 'metadata', []);

        return match ($type) {
            StripeEvent::TYPE_CHECKOUT_SESSION_COMPLETED => WalletStripeMetadata::isWallet($metadata) && ProcessWalletStripeEvent::isPaidInDollars($object),
            StripeEvent::TYPE_PAYMENT_INTENT_SUCCEEDED, StripeEvent::TYPE_CHARGE_REFUNDED => WalletStripeMetadata::isWallet($metadata),
            StripeEvent::TYPE_PAYMENT_INTENT_PAYMENT_FAILED => data_get($metadata, WalletStripeMetadata::TYPE) === WalletTransactionType::AutoTopUp->value,
            StripeEvent::TYPE_CHARGE_DISPUTE_CLOSED => data_get($object, 'status') === StripeDispute::STATUS_LOST && filled(data_get($object, 'payment_intent')),
        };
    }
}
