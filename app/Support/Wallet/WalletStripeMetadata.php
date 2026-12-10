<?php

declare(strict_types=1);

namespace App\Support\Wallet;

use App\Enums\Wallet\WalletTransactionType;
use Illuminate\Support\Arr;
use Stripe\Checkout\Session as StripeCheckoutSession;

final class WalletStripeMetadata
{
    public const string ACCOUNT_ID = 'trypost_wallet_account_id';

    public const string AMOUNT_MICROS = 'trypost_wallet_amount_micros';

    public const string TYPE = 'trypost_wallet_type';

    public const string ACTOR_ID = 'trypost_wallet_actor_id';

    public const string CURRENCY = 'trypost_wallet_currency';

    public const string DOLLARS = 'usd';

    /**
     * @return array<string, string|int>
     */
    public static function for(string $accountId, int $amountMicros, WalletTransactionType $type, ?string $actorId): array
    {
        return Arr::whereNotNull([
            self::ACCOUNT_ID => $accountId,
            self::AMOUNT_MICROS => $amountMicros,
            self::TYPE => $type->value,
            self::ACTOR_ID => $actorId,
            self::CURRENCY => self::DOLLARS,
        ]);
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public static function isWallet(array $metadata): bool
    {
        return filled(data_get($metadata, self::ACCOUNT_ID));
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public static function isDollars(array $metadata): bool
    {
        return data_get($metadata, self::CURRENCY) === self::DOLLARS;
    }

    /**
     * Adaptive Pricing may charge the customer in their own currency; the
     * session then names it and keeps the dollars as the source currency
     * (the listener flattens `currency_conversion.source_currency`).
     *
     * @param  array<string, mixed>  $session
     */
    public static function isPaidInDollars(array $session): bool
    {
        if (data_get($session, 'payment_status') !== StripeCheckoutSession::PAYMENT_STATUS_PAID) {
            return false;
        }

        $chargedIn = data_get($session, 'source_currency') ?? data_get($session, 'currency');

        return $chargedIn === self::DOLLARS;
    }
}
