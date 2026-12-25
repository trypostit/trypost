<?php

declare(strict_types=1);

namespace App\Enums\SocialAccount;

enum GoogleService: string
{
    case YouTube = 'youtube';
    case GoogleBusiness = 'google_business';
    case PendingConnection = 'pending_connection';

    public static function fromPlatform(Platform $platform): self
    {
        return match ($platform) {
            Platform::YouTube => self::YouTube,
            Platform::GoogleBusiness => self::GoogleBusiness,
        };
    }
}
