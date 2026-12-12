<?php

declare(strict_types=1);

namespace App\Dto\Wallet;

use App\Enums\Billing\Currency;
use App\Exceptions\Wallet\ExchangeRateUnavailableException;
use App\Support\Wallet\Micros;
use App\Support\Wallet\WalletStripeMetadata;

/**
 * What a top-up charges the card for its dollars of credit: the same cents in
 * dollars, or in reais at `UsdBrlRate` rounded up to the centavo.
 */
final readonly class TopUpPayment
{
    public function __construct(public Currency $currency, public int $amountMinorUnits, public ?float $usdBrlRate = null) {}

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

    public static function inReais(int $usdCents, float $usdBrlRate): self
    {
        return new self(Currency::Brl, (int) ceil(round($usdCents * $usdBrlRate, 6)), $usdBrlRate);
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
            (int) data_get($metadata, WalletStripeMetadata::PAYMENT_AMOUNT_MINOR_UNITS),
            transform(data_get($metadata, WalletStripeMetadata::USD_BRL_RATE), fn (string $rate): float => (float) $rate),
        );
    }

    /**
     * @return array{currency: string, amount: int, rate: float|null}
     */
    public function toArray(): array
    {
        return ['currency' => $this->currency->value, 'amount' => $this->amountMinorUnits, 'rate' => $this->usdBrlRate];
    }
}
