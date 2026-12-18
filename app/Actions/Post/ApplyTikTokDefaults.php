<?php

declare(strict_types=1);

namespace App\Actions\Post;

use App\Enums\SocialAccount\Platform;
use App\Enums\TikTok\PrivacyLevel;
use App\Models\SocialAccount;
use App\Models\Workspace;
use App\Services\Social\TikTokCreatorInfo;
use Illuminate\Support\Arr;

class ApplyTikTokDefaults
{
    private const array DEFAULTED_KEYS = ['privacy_level', 'allow_comments'];

    /**
     * @param  list<array<string, mixed>>  $destinations
     * @return list<array<string, mixed>>
     */
    public static function execute(Workspace $workspace, array $destinations): array
    {
        $tiktokAccounts = SocialAccount::query()
            ->where('workspace_id', $workspace->id)
            ->where('platform', Platform::TikTok)
            ->whereIn('id', Arr::pluck($destinations, 'social_account_id'))
            ->get()
            ->keyBy('id');

        return array_map(function (array $destination) use ($tiktokAccounts): array {
            $account = $tiktokAccounts->get(data_get($destination, 'social_account_id'));
            $meta = data_get($destination, 'meta', []);

            if ($account === null || ! is_array($meta) || Arr::has($meta, self::DEFAULTED_KEYS)) {
                return $destination;
            }

            return [...$destination, 'meta' => [...self::defaultsFor($account), ...$meta]];
        }, $destinations);
    }

    /**
     * @return array{allow_comments: bool, privacy_level?: string}
     */
    private static function defaultsFor(SocialAccount $account): array
    {
        $creatorInfo = app(TikTokCreatorInfo::class)->fetch($account);
        $defaults = ['allow_comments' => ! data_get($creatorInfo, 'comment_disabled', false)];

        if (in_array(PrivacyLevel::PublicToEveryone->value, data_get($creatorInfo, 'privacy_level_options', []), true)) {
            $defaults['privacy_level'] = PrivacyLevel::PublicToEveryone->value;
        }

        return $defaults;
    }
}
