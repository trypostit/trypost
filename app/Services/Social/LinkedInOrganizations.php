<?php

declare(strict_types=1);

namespace App\Services\Social;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * The LinkedIn Pages (organizations) a member administers, as LinkedIn
 * returns them (id, localizedName, vanityName, logoV2). Read when a member connects
 * and again when a connected Page's stored profile comes due for a refresh.
 */
class LinkedInOrganizations
{
    /**
     * Null when LinkedIn refused the request, so a caller can tell "no Pages"
     * from "could not ask".
     *
     * @return list<array<string, mixed>>|null
     */
    public static function administeredBy(string $accessToken): ?array
    {
        $response = Http::withToken($accessToken)
            ->get(config('trypost.platforms.linkedin.api').'/v2/organizationAcls', [
                'q' => 'roleAssignee',
                'role' => 'ADMINISTRATOR',
                'projection' => '(elements*(organization~(id,localizedName,vanityName,logoV2(original~:playableStreams))))',
            ]);

        if ($response->failed()) {
            Log::error('LinkedIn Organizations fetch error', [
                'error' => $response->body(),
            ]);

            return null;
        }

        return $response->collect('elements')
            ->filter(fn (array $entry): bool => filled(data_get($entry, 'organization~.id')))
            ->pluck('organization~')
            ->values()
            ->all();
    }
}
