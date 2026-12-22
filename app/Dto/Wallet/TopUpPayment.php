<?php

declare(strict_types=1);

namespace App\Dto\Wallet;

use App\Enums\Billing\Currency;
use App\Exceptions\Wallet\ExchangeRateUnavailableException;
use App\Support\Wallet\Micros;
use App\Support\Wallet\WalletStripeMetadata;
use Illuminate\Support\Number;

/**
 * What a top-up charges the card for its dollars of credit: the same cents in
 * dollars, or in another currency at `ExchangeRate` rounded up to its minor unit.
 */
final readonly class TopUpPayment
{
    public function __construct(public Currency $currency, public int $amountMinorUnits, public ?float $exchangeRate = null, public ?string $paymentMethodId = null) {}

    /**
     * @throws ExchangeRateUnavailableException
     */
    public static function quote(int $amountMicros, Currency $currency, ?float $exchangeRate, ?string $paymentMethodId = null): self
    {
        $cents = Micros::toCents($amountMicros);

        if ($currency === Currency::Usd) {
            return new self(Currency::Usd, $cents, null, $paymentMethodId);
        }

        $rate = $exchangeRate ?? throw new ExchangeRateUnavailableException($currency);

        return new self($currency, (int) ceil(round($cents * $rate, 6)), $rate, $paymentMethodId);
    }

    /**
     * @param  array{currency: string, amount: int, rate?: float|null, payment_method?: string|null}  $payment
     */
    public static function fromArray(array $payment): self
    {
        return new self(Currency::from(data_get($payment, 'currency')), (int) data_get($payment, 'amount'), data_get($payment, 'rate'), data_get($payment, 'payment_method'));
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public static function fromMetadata(array $metadata): self
    {
        return new self(
            Currency::from((string) data_get($metadata, WalletStripeMetadata::PAYMENT_CURRENCY)),
            (int) data_get($metadata, WalletStripeMetadata::PAYMENT_AMOUNT_MINOR_UNITS),
            transform(data_get($metadata, WalletStripeMetadata::EXCHANGE_RATE), fn (string $rate): float => (float) $rate),
        );
    }

    public static function itemName(int $amountMicros, string $locale): string
    {
        return __('billing.wallet.checkout_item', [
            'amount' => Number::format(Micros::toDollars($amountMicros), precision: 2, locale: $locale),
        ], $locale);
    }

    /**
     * @return array{currency: string, amount: int, rate: float|null, payment_method: string|null}
     */
    public function toArray(): array
    {
        return ['currency' => $this->currency->value, 'amount' => $this->amountMinorUnits, 'rate' => $this->exchangeRate, 'payment_method' => $this->paymentMethodId];
    }
}
