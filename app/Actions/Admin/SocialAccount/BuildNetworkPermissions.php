<?php

declare(strict_types=1);

namespace App\Actions\Admin\SocialAccount;

use App\Enums\SocialAccount\GatedFeature;
use App\Enums\SocialAccount\Platform;
use App\Support\ChannelPermissions;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

class BuildNetworkPermissions
{
    /**
     * @return list<array{
     *     platform: string,
     *     label: string,
     *     scopes: list<array{scope: string, needed_to_connect: bool, features: list<string>}>,
     *     features: list<array{feature: string, enabled: bool, missing: list<string>}>
     * }>
     */
    public static function execute(): array
    {
        return collect(Platform::enabled())
            ->map(fn (Platform $platform): array => self::platformPermissions($platform))
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private static function platformPermissions(Platform $platform): array
    {
        $requested = ChannelPermissions::requestedScopes($platform);
        $neededToConnect = self::scopesNeededToConnect($platform);
        $features = collect(GatedFeature::cases())
            ->filter(fn (GatedFeature $feature): bool => filled(ChannelPermissions::scopes($platform, $feature)));

        return [
            'platform' => $platform->value,
            'label' => $platform->label(),
            'scopes' => collect($requested)
                ->merge(ChannelPermissions::inboxConnectScopes($platform))
                ->unique()
                ->map(fn (string $scope): array => [
                    'scope' => $scope,
                    'needed_to_connect' => $neededToConnect->contains($scope),
                    'features' => $features
                        ->filter(fn (GatedFeature $feature): bool => self::featureUsesScope($platform, $feature, $scope))
                        ->map->value
                        ->values()
                        ->all(),
                ])
                ->values()
                ->all(),
            'features' => $features
                ->map(fn (GatedFeature $feature): array => [
                    'feature' => $feature->value,
                    'enabled' => ChannelPermissions::enabled($platform, $feature),
                    'missing' => ChannelPermissions::missingFrom($requested, $platform, $feature),
                ])
                ->values()
                ->all(),
        ];
    }

    /**
     * A requirement may be a list of alternative scopes (Mastodon's
     * `write:statuses` or `write`).
     *
     * @return Collection<int, string>
     */
    private static function scopesNeededToConnect(Platform $platform): Collection
    {
        return collect([...ChannelPermissions::requiredScopes($platform), ...ChannelPermissions::scopes($platform, GatedFeature::Publish)])
            ->flatMap(Arr::wrap(...))
            ->unique()
            ->values();
    }

    private static function featureUsesScope(Platform $platform, GatedFeature $feature, string $scope): bool
    {
        return collect(ChannelPermissions::scopes($platform, $feature))
            ->map(Arr::wrap(...))
            ->contains(fn (array $alternatives): bool => collect($alternatives)->contains($scope));
    }
}
