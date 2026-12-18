<?php

declare(strict_types=1);

namespace App\Actions\Post;

use App\Enums\SocialAccount\Platform;
use App\Enums\TikTok\PrivacyLevel;
use App\Models\SocialAccount;
use App\Models\Workspace;
use Illuminate\Support\Arr;

class ApplyTikTokDefaults
{
    private const array DEFAULTS = [
        'privacy_level' => PrivacyLevel::PublicToEveryone->value,
        'allow_comments' => true,
    ];

    /**
     * @param  list<array<string, mixed>>  $destinations
     * @return list<array<string, mixed>>
     */
    public static function execute(Workspace $workspace, array $destinations): array
    {
        $tiktokAccountIds = SocialAccount::query()
            ->where('workspace_id', $workspace->id)
            ->where('platform', Platform::TikTok)
            ->whereIn('id', Arr::pluck($destinations, 'social_account_id'))
            ->pluck('id');

        return array_map(function (array $destination) use ($tiktokAccountIds): array {
            $meta = data_get($destination, 'meta', []);

            if (! $tiktokAccountIds->contains(data_get($destination, 'social_account_id')) || ! is_array($meta)) {
                return $destination;
            }

            return [...$destination, 'meta' => [...self::DEFAULTS, ...$meta]];
        }, $destinations);
    }
}
