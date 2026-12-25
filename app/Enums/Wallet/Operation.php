<?php

declare(strict_types=1);

namespace App\Enums\Wallet;

/** @see https://docs.x.com/x-api/getting-started/pricing */
enum Operation: string
{
    case XPostCreate = 'x.post.create';
    case XPostCreateWithLink = 'x.post.create_with_link';
    case XPostRead = 'x.post.read';
    case XUserRead = 'x.user.read';
    case XMediaMetadataCreate = 'x.media_metadata.create';
    case XDmEventRead = 'x.dm_event.read';
    case XDmCreate = 'x.dm.create';

    public function priceMicros(): int
    {
        return match ($this) {
            self::XPostCreate => 15_000,
            self::XPostCreateWithLink => 200_000,
            self::XPostRead => 5_000,
            self::XUserRead => 10_000,
            self::XMediaMetadataCreate => 5_000,
            self::XDmEventRead => 10_000,
            self::XDmCreate => 15_000,
        };
    }

    public function costMicros(int $quantity): int
    {
        return $this->priceMicros() * $quantity;
    }

    public function isWrite(): bool
    {
        return match ($this) {
            self::XPostCreate,
            self::XPostCreateWithLink,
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
            self::XPostCreateWithLink => true,
            self::XPostRead,
            self::XUserRead,
            self::XMediaMetadataCreate,
            self::XDmEventRead,
            self::XDmCreate => false,
        };
    }

    /** @return list<self> */
    public static function xPostCreates(): array
    {
        return collect(self::cases())->filter(fn (self $operation): bool => $operation->isXPostCreate())->values()->all();
    }
}
