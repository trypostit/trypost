<?php

declare(strict_types=1);

namespace App\Support\Social;

use App\Enums\SocialAccount\Platform;
use App\Enums\SocialAccount\Status;

final class NetworkFilter
{
    public const array RECONNECT_STATUSES = [Status::TokenExpired, Status::Disconnected];

    /** @return list<string> */
    public static function options(): array
    {
        return collect(Platform::enabledCases())
            ->map(fn (Platform $platform): string => $platform->network())
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  list<string>  $networks
     * @return list<Platform>
     */
    public static function platformsFor(array $networks): array
    {
        return collect(Platform::cases())
            ->filter(fn (Platform $platform): bool => collect($networks)->contains($platform->network()))
            ->values()
            ->all();
    }
}
