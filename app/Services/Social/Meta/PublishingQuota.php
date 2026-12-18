<?php

declare(strict_types=1);

namespace App\Services\Social\Meta;

use App\Enums\SocialAccount\Platform;
use App\Models\SocialAccount;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;

class PublishingQuota
{
    private const int CONNECT_TIMEOUT_SECONDS = 3;

    private const int TIMEOUT_SECONDS = 5;

    private const array PLATFORMS = [Platform::Instagram, Platform::InstagramFacebook, Platform::Threads];

    public function remaining(SocialAccount $account): ?int
    {
        if (! collect(self::PLATFORMS)->contains($account->platform)) {
            return null;
        }

        try {
            $response = Http::connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
                ->timeout(self::TIMEOUT_SECONDS)
                ->get($this->endpoint($account), [
                    'fields' => 'quota_usage,config',
                    'access_token' => $account->access_token,
                ])
                ->throw();
        } catch (ConnectionException|RequestException) {
            return null;
        }

        $total = $response->json('data.0.config.quota_total');
        $usage = $response->json('data.0.quota_usage');

        if (! is_numeric($total) || ! is_numeric($usage)) {
            return null;
        }

        return (int) $total - (int) $usage;
    }

    private function endpoint(SocialAccount $account): string
    {
        $edge = match ($account->platform) {
            Platform::Instagram, Platform::InstagramFacebook => 'content_publishing_limit',
            Platform::Threads => 'threads_publishing_limit',
        };

        return "{$account->platform->graphApiUrl()}/{$account->platform_user_id}/{$edge}";
    }
}
