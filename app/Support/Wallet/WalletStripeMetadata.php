<?php

declare(strict_types=1);

namespace App\Support\Wallet;

use App\Enums\Wallet\WalletTransactionType;

final class WalletStripeMetadata
{
    public const string ACCOUNT_ID = 'trypost_wallet_account_id';

    public const string AMOUNT_MICROS = 'trypost_wallet_amount_micros';

    public const string TYPE = 'trypost_wallet_type';

    public const string ACTOR_ID = 'trypost_wallet_actor_id';

    /**
     * @return array<string, string|int>
     */
    public static function for(string $accountId, int $amountMicros, WalletTransactionType $type, ?string $actorId): array
    {
        return array_filter([
            self::ACCOUNT_ID => $accountId,
            self::AMOUNT_MICROS => $amountMicros,
            self::TYPE => $type->value,
            self::ACTOR_ID => $actorId,
        ], filled(...));
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    public static function isWallet(array $metadata): bool
    {
        return filled(data_get($metadata, self::ACCOUNT_ID));
    }
}
