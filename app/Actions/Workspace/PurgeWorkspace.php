<?php

declare(strict_types=1);

namespace App\Actions\Workspace;

use App\Actions\Analytics\PurgeYouTubeData;
use App\Actions\Media\DeleteOwnedMedia;
use App\Enums\SocialAccount\Platform;
use App\Jobs\Billing\ShrinkChannelQuantity;
use App\Jobs\RevokeGoogleGrant;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\Workspace;
use App\Support\Social\GoogleBusinessDerivativeCleaner;
use App\Support\Social\GoogleGrantUsage;

class PurgeWorkspace
{
    /**
     * Delete every media row of the workspace (files go after commit) and the
     * workspace itself. Related posts/accounts/labels/etc. cascade via FK.
     */
    public static function execute(Workspace $workspace): void
    {
        $workspace->posts()
            ->where('platform', Platform::GoogleBusiness)
            ->select(['id'])
            ->each(fn (Post $post) => app(GoogleBusinessDerivativeCleaner::class)->cleanup($post));

        $workspace->socialAccounts()
            ->whereIn('platform', GoogleGrantUsage::PLATFORMS)
            ->each(function (SocialAccount $account): void {
                PurgeYouTubeData::forChannel($account);
                RevokeGoogleGrant::queueFor($account);
            });

        DeleteOwnedMedia::forWorkspace($workspace);
        $workspace->delete();

        ShrinkChannelQuantity::queueFor($workspace->account_id);
    }
}
