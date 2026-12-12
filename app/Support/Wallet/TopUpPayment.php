<?php

declare(strict_types=1);

namespace App\Support\Wallet;

use App\Enums\Billing\Currency;
use App\Exceptions\Wallet\ExchangeRateUnavailableException;

/**
 * What a top-up charges the card for its dollars of credit: the same cents in
 * dollars, or in reais at `UsdBrlRate` rounded up to the centavo.
 */
final readonly class TopUpPayment
{
    public function __construct(public Currency $currency, public int $amount, public ?float $rate = null) {}

    /**
     * @throws ExchangeRateUnavailableException
     */
    public static function quote(int $amountMicros, Currency $currency, ?float $usdBrlRate): self
    {
        $cents = Micros::toCents($amountMicros);

        return match ($currency) {
            Currency::Usd => new self(Currency::Usd, $cents),
            Currency::Brl => self::inReais($cents, $usdBrlRate ?? throw new ExchangeRateUnavailableException),
        };
    }

    public static function inReais(int $cents, float $rate): self
    {
        return new self(Currency::Brl, (int) ceil(round($cents * $rate, 6)), $rate);
    }

    /**
     * @param  array{currency: string, amount: int, rate?: float|null}  $payment
     */
    public static function fromArray(array $payment): self
    {
        return new self(Currency::from(data_get($payment, 'currency')), (int) data_get($payment, 'amount'), data_get($payment, 'rate'));
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public static function fromMetadata(array $metadata): self
    {
        return new self(
            Currency::from((string) data_get($metadata, WalletStripeMetadata::PAYMENT_CURRENCY)),
            (int) data_get($metadata, WalletStripeMetadata::PAYMENT_AMOUNT),
            transform(data_get($metadata, WalletStripeMetadata::RATE), fn (string $rate): float => (float) $rate),
        );
    }

    /**
     * @return array{currency: string, amount: int, rate: float|null}
     */
    public function toArray(): array
    {
        return ['currency' => $this->currency->value, 'amount' => $this->amount, 'rate' => $this->rate];
    }
}
