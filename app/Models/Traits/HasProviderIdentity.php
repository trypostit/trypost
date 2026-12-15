<?php

declare(strict_types=1);

namespace App\Models\Traits;

use App\Models\SocialAccount;
use Illuminate\Database\Eloquent\Builder;

trait HasProviderIdentity
{
    /** @return array{workspace_id: string, network: string, platform_user_id: string} */
    public static function providerIdentityFor(SocialAccount $account): array
    {
        return [
            'workspace_id' => $account->workspace_id,
            'network' => $account->platform->network(),
            'platform_user_id' => $account->platform_user_id,
        ];
    }

    public function scopeForProviderIdentity(Builder $query, SocialAccount $account): Builder
    {
        return $query->where(static::providerIdentityFor($account));
    }
}
