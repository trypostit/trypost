<?php

declare(strict_types=1);

namespace App\Support\Wallet;

use App\Dto\Wallet\TopUpPayment;
use App\Enums\Wallet\TransactionType;
use App\Models\Account;
use App\Models\Wallet;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Arr;
use Stripe\Checkout\Session as StripeCheckoutSession;
use Stripe\Refund as StripeRefund;

final class WalletStripeMetadata
{
    public const string ACCOUNT_ID = 'trypost_wallet_account_id';

    public const string AMOUNT_MICROS = 'trypost_wallet_amount_micros';

    public const string TYPE = 'trypost_wallet_type';

    public const string ACTOR_ID = 'trypost_wallet_actor_id';

    public const string PAYMENT_CURRENCY = 'trypost_wallet_payment_currency';

    public const string PAYMENT_AMOUNT_MINOR_UNITS = 'trypost_wallet_payment_amount';

    public const string EXCHANGE_RATE = 'trypost_wallet_rate';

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
            self::PAYMENT_CURRENCY => $payment->currency->value,
            self::PAYMENT_AMOUNT_MINOR_UNITS => $payment->amountMinorUnits,
            self::EXCHANGE_RATE => transform($payment->exchangeRate, fn (float $rate): string => (string) $rate),
        ]);
    }

    /**
     * @param  array<string, mixed>  $object
     * @return array<string, mixed>
     */
    public static function fromObject(array $object): array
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
    public static function wallet(array $metadata): ?Wallet
    {
        if (! self::isWallet($metadata)) {
            return null;
        }

        $accountId = data_get($metadata, self::ACCOUNT_ID);
        $wallet = Wallet::query()->where('account_id', $accountId)->first();

        if (filled($wallet)) {
            return $wallet;
        }

        if (Account::query()->whereKey($accountId)->doesntExist()) {
            return null;
        }

        throw (new ModelNotFoundException)->setModel(Wallet::class);
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public static function amountMicros(array $metadata): int
    {
        return (int) data_get($metadata, self::AMOUNT_MICROS);
    }

    /**
     * @param  array<string, mixed>  $session
     */
    public static function isPaidAsQuoted(array $session): bool
    {
        if (data_get($session, 'payment_status') !== StripeCheckoutSession::PAYMENT_STATUS_PAID) {
            return false;
        }

        return self::matchesQuote($session, (int) data_get($session, 'amount_total'));
    }

    /**
     * @param  array<string, mixed>  $paymentIntent
     */
    public static function isChargedAsQuoted(array $paymentIntent): bool
    {
        return self::matchesQuote($paymentIntent, (int) data_get($paymentIntent, 'amount'));
    }

    /**
     * @param  array<string, mixed>  $object
     */
    private static function matchesQuote(array $object, int $amount): bool
    {
        $metadata = self::fromObject($object);
        $paymentCurrency = data_get($metadata, self::PAYMENT_CURRENCY);

        if (blank($paymentCurrency) || data_get($object, 'currency') !== $paymentCurrency) {
            return false;
        }

        return $amount === (int) data_get($metadata, self::PAYMENT_AMOUNT_MINOR_UNITS);
    }
}
