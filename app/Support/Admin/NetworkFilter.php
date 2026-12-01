<?php

declare(strict_types=1);

namespace App\Support\Admin;

use App\Enums\SocialAccount\Platform;

final class NetworkFilter
{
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
