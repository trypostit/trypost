<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\SocialAccount\Platform;
use App\Models\SocialAccount;
use App\Support\Social\PendingConnection;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Google revokes the user's whole grant to one OAuth client, so it waits until
 * no channel on that client still runs on that Google user, checked when it
 * runs to cover a reconnect meanwhile. YouTube and Google Business share a
 * client only when an install points both at the same one.
 */
class RevokeGoogleGrant implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public const array GOOGLE_PLATFORMS = [Platform::YouTube, Platform::GoogleBusiness];

    public int $tries = 3;

    public function __construct(
        public Platform $platform,
        public string $googleUserId,
        public string $token,
    ) {}

    /**
     * Waits out a pending connection: revoking a Google grant kills the tokens
     * a reconnect of the same Google account just received.
     */
    public static function queueFor(SocialAccount $account): void
    {
        if (! collect(self::GOOGLE_PLATFORMS)->contains($account->platform)) {
            return;
        }

        $token = $account->refresh_token ?: $account->access_token;
        $googleUserId = data_get($account->meta, 'google_user_id');

        if (blank($token) || blank($googleUserId)) {
            return;
        }

        self::dispatch($account->platform, (string) $googleUserId, $token)
            ->delay(now()->addMinutes(PendingConnection::TTL_MINUTES + 1))
            ->afterCommit();
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 600];
    }

    public function handle(): void
    {
        if ($this->grantStillUsed()) {
            return;
        }

        $response = Http::asForm()
            ->timeout(15)
            ->post(config("trypost.platforms.{$this->platform->value}.oauth_api").'/revoke', ['token' => $this->token]);

        if ($response->successful() || $response->status() === Response::HTTP_BAD_REQUEST) {
            return;
        }

        if ($response->serverError() || $response->tooManyRequests()) {
            $response->throw();
        }

        Log::error('Google refused to revoke a grant', ['platform' => $this->platform->value, 'status' => $response->status()]);
    }

    public function failed(?Throwable $exception): void
    {
        Log::error('Revoking a Google grant failed', ['platform' => $this->platform->value, 'error' => $exception?->getMessage()]);
    }

    /**
     * @return list<Platform>
     */
    private function platformsOnTheSameClient(): array
    {
        $youtubeClient = config('services.google.client_id');

        if (filled($youtubeClient) && $youtubeClient === config('services.google-business.client_id')) {
            return self::GOOGLE_PLATFORMS;
        }

        return [$this->platform];
    }

    private function grantStillUsed(): bool
    {
        return SocialAccount::query()
            ->whereIn('platform', $this->platformsOnTheSameClient())
            ->where('meta->google_user_id', $this->googleUserId)
            ->exists();
    }
}
