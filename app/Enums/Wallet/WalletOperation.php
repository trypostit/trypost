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
    case XDmCreate = 'x.dm.create';
    case XDmEventRead = 'x.dm_event.read';

    public function priceMicros(): int
    {
        return match ($this) {
            self::XPostCreate => 15_000,
            self::XPostCreateWithUrl => 200_000,
            self::XPostRead => 5_000,
            self::XUserRead => 10_000,
            self::XMediaMetadataCreate => 5_000,
            self::XDmCreate => 15_000,
            self::XDmEventRead => 10_000,
        };
    }

    public function costOf(int $quantity): int
    {
        return $this->priceMicros() * $quantity;
    }

    public function provider(): WalletProvider
    {
        return match ($this) {
            self::XPostCreate,
            self::XPostCreateWithUrl,
            self::XPostRead,
            self::XUserRead,
            self::XMediaMetadataCreate,
            self::XDmCreate,
            self::XDmEventRead => WalletProvider::X,
        };
    }

    public function isWrite(): bool
    {
        return match ($this) {
            self::XPostCreate,
            self::XPostCreateWithUrl,
            self::XMediaMetadataCreate,
            self::XDmCreate => true,
            self::XPostRead,
            self::XUserRead,
            self::XDmEventRead => false,
        };
    }

    public function isXPostCreate(): bool
    {
        return match ($this) {
            self::XPostCreate,
            self::XPostCreateWithUrl => true,
            self::XPostRead,
            self::XUserRead,
            self::XMediaMetadataCreate,
            self::XDmCreate,
            self::XDmEventRead => false,
        };
    }
}
