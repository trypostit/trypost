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

    public function remaining(SocialAccount $account): ?int
    {
        $endpoint = $this->endpoint($account);

        if ($endpoint === null) {
            return null;
        }

        try {
            $response = Http::connectTimeout(self::CONNECT_TIMEOUT_SECONDS)
                ->timeout(self::TIMEOUT_SECONDS)
                ->get($endpoint, [
                    'fields' => 'quota_usage,config',
                    'access_token' => $account->access_token,
                ])
                ->throw();
        } catch (ConnectionException|RequestException) {
            return null;
        }

        $total = data_get($response->json(), 'data.0.config.quota_total');
        $usage = data_get($response->json(), 'data.0.quota_usage');

        if (! is_numeric($total) || ! is_numeric($usage)) {
            return null;
        }

        return (int) $total - (int) $usage;
    }

    private function endpoint(SocialAccount $account): ?string
    {
        return match ($account->platform) {
            Platform::Instagram, Platform::InstagramFacebook => "{$account->platform->graphApiUrl()}/{$account->platform_user_id}/content_publishing_limit",
            Platform::Threads => "{$account->platform->graphApiUrl()}/{$account->platform_user_id}/threads_publishing_limit",
            default => null,
        };
    }
}
