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
    case XDirectMessageEventRead = 'x.dm_event.read';
    case XDirectMessageCreate = 'x.dm.create';

    public function priceMicros(): int
    {
        return match ($this) {
            self::XPostCreate => 15_000,
            self::XPostCreateWithLink => 200_000,
            self::XPostRead => 5_000,
            self::XUserRead => 10_000,
            self::XMediaMetadataCreate => 5_000,
            self::XDirectMessageEventRead => 10_000,
            self::XDirectMessageCreate => 15_000,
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
            self::XDirectMessageCreate => true,
            self::XPostRead,
            self::XUserRead,
            self::XDirectMessageEventRead => false,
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
            self::XDirectMessageEventRead,
            self::XDirectMessageCreate => false,
        };
    }

    /** @return list<self> */
    public static function xPostCreates(): array
    {
        return collect(self::cases())->filter(fn (self $operation): bool => $operation->isXPostCreate())->values()->all();
    }
}
