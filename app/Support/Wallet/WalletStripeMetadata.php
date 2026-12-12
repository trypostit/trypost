<?php

declare(strict_types=1);

namespace App\Support\Wallet;

use App\Enums\Wallet\TransactionType;
use Illuminate\Support\Arr;
use Stripe\Checkout\Session as StripeCheckoutSession;
use Stripe\Refund as StripeRefund;

final class WalletStripeMetadata
{
    public const string ACCOUNT_ID = 'trypost_wallet_account_id';

    public const string AMOUNT_MICROS = 'trypost_wallet_amount_micros';

    public const string TYPE = 'trypost_wallet_type';

    public const string ACTOR_ID = 'trypost_wallet_actor_id';

    public const string CURRENCY = 'trypost_wallet_currency';

    public const string DOLLARS = 'usd';

    public const string PAYMENT_CURRENCY = 'trypost_wallet_payment_currency';

    public const string PAYMENT_AMOUNT = 'trypost_wallet_payment_amount';

    public const string RATE = 'trypost_wallet_rate';

    /**
     * @return array<string, string|int>
     */
    public static function for(string $accountId, int $amountMicros, TransactionType $type, ?string $actorId, TopUpPayment $payment): array
    {
        return Arr::whereNotNull([
            self::ACCOUNT_ID => $accountId,
            self::AMOUNT_MICROS => $amountMicros,
            self::TYPE => $type->value,
            self::ACTOR_ID => $actorId,
            self::CURRENCY => self::DOLLARS,
            self::PAYMENT_CURRENCY => $payment->currency->value,
            self::PAYMENT_AMOUNT => $payment->amount,
            self::RATE => transform($payment->rate, fn (float $rate): string => (string) $rate),
        ]);
    }

    /**
     * @param  array<string, mixed>  $object
     * @return array<string, mixed>
     */
    public static function of(array $object): array
    {
        return (array) data_get($object, 'metadata', []);
    }

    /**
     * @param  array<string, mixed>  $refund
     */
    public static function isUndoneRefund(array $refund): bool
    {
        if (blank(data_get($refund, 'charge'))) {
            return false;
        }

        return collect([StripeRefund::STATUS_FAILED, StripeRefund::STATUS_CANCELED])->containsStrict(data_get($refund, 'status'));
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
     * @param  array<string, mixed>  $session
     */
    public static function isPaidAsQuoted(array $session): bool
    {
        if (data_get($session, 'payment_status') !== StripeCheckoutSession::PAYMENT_STATUS_PAID) {
            return false;
        }

        return self::chargedAsQuoted($session, (int) data_get($session, 'amount_total'));
    }

    /**
     * @param  array<string, mixed>  $paymentIntent
     */
    public static function isChargedAsQuoted(array $paymentIntent): bool
    {
        return self::chargedAsQuoted($paymentIntent, (int) data_get($paymentIntent, 'amount'));
    }

    /**
     * @param  array<string, mixed>  $object
     */
    private static function chargedAsQuoted(array $object, int $amount): bool
    {
        $metadata = self::of($object);
        $paymentCurrency = data_get($metadata, self::PAYMENT_CURRENCY);

        if (blank($paymentCurrency) || data_get($object, 'currency') !== $paymentCurrency) {
            return false;
        }

        return $amount === (int) data_get($metadata, self::PAYMENT_AMOUNT);
    }
}
