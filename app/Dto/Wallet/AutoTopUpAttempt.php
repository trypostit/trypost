<?php

declare(strict_types=1);

namespace App\Dto\Wallet;

use App\Enums\Wallet\TransactionType;
use App\Models\Wallet;
use App\Support\Wallet\WalletStripeMetadata;

/** What a reserved auto top-up asks of Stripe, the same on every retry. */
final readonly class AutoTopUpAttempt
{
    /**
     * @param  array<string, string|int>  $metadata
     */
    private function __construct(
        public int $startedAt,
        public string $customerId,
        public TopUpPayment $payment,
        public array $metadata,
        public string $description,
        public string $idempotencyKey,
    ) {}

    public static function fromReservation(Wallet $wallet): self
    {
        $startedAt = $wallet->auto_top_up_pending_at->getTimestamp();
        $amountMicros = (int) $wallet->auto_top_up_pending_amount_micros;
        $payment = TopUpPayment::fromArray($wallet->auto_top_up_pending_payment);

        return new self(
            startedAt: $startedAt,
            customerId: $wallet->account->stripeId(),
            payment: $payment,
            metadata: WalletStripeMetadata::for($wallet->account_id, $amountMicros, TransactionType::AutoTopUp, null, $payment),
            description: TopUpPayment::itemName($amountMicros, $wallet->account->owner->preferredLocale()),
            idempotencyKey: "wallet-auto-top-up:{$wallet->id}:{$startedAt}",
        );
    }
}
