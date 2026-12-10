<?php

declare(strict_types=1);

namespace App\Enums\Wallet;

/** @see https://docs.x.com/x-api/getting-started/pricing */
enum WalletOperation: string
{
    case XPostCreate = 'x.post.create';
    case XPostCreateWithUrl = 'x.post.create_with_url';
    case XPostRead = 'x.post.read';
    case XUserRead = 'x.user.read';
    case XMediaMetadataCreate = 'x.media_metadata.create';

    public function priceMicros(): int
    {
        return match ($this) {
            self::XPostCreate => 15_000,
            self::XPostCreateWithUrl => 200_000,
            self::XPostRead => 5_000,
            self::XUserRead => 10_000,
            self::XMediaMetadataCreate => 5_000,
        };
    }

    public function costOf(int $quantity): int
    {
        return $this->priceMicros() * $quantity;
    }

    public function isWrite(): bool
    {
        return match ($this) {
            self::XPostCreate,
            self::XPostCreateWithUrl,
            self::XMediaMetadataCreate => true,
            self::XPostRead,
            self::XUserRead => false,
        };
    }

    public function isXPostCreate(): bool
    {
        return match ($this) {
            self::XPostCreate,
            self::XPostCreateWithUrl => true,
            self::XPostRead,
            self::XUserRead,
            self::XMediaMetadataCreate => false,
        };
    }

    /** @return list<self> */
    public static function xPostCreates(): array
    {
        return collect(self::cases())->filter(fn (self $operation): bool => $operation->isXPostCreate())->values()->all();
    }
}
