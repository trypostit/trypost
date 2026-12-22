<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\SocialAccount\Platform;
use App\Models\SocialAccount;
use App\Support\Social\GoogleGrantUsage;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Google revokes the user's whole grant to TryPost's Google Cloud project, so the
 * revoke is decided when it runs: it waits while the same Google user is being
 * connected and is skipped while another channel still holds a token for it.
 */
class RevokeGoogleGrant implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public const int DELAY_MINUTES = 2;

    private const int PENDING_RECHECK_SECONDS = 60;

    public int $maxExceptions = 3;

    public function __construct(
        public Platform $platform,
        public string $googleUserId,
        public string $token,
    ) {}

    public static function queueFor(SocialAccount $account): void
    {
        if (! collect(GoogleGrantUsage::PLATFORMS)->contains($account->platform)) {
            return;
        }

        $token = $account->refresh_token ?: $account->access_token;
        $googleUserId = data_get($account->meta, 'google_user_id');

        if (blank($token) || blank($googleUserId)) {
            return;
        }

        self::dispatch($account->platform, (string) $googleUserId, $token)
            ->delay(now()->addMinutes(self::DELAY_MINUTES))
            ->afterCommit();
    }

    public function retryUntil(): DateTimeInterface
    {
        return now()->addDay();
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
        if (GoogleGrantUsage::isPending($this->googleUserId)) {
            $this->release(self::PENDING_RECHECK_SECONDS);

            return;
        }

        if (GoogleGrantUsage::isUsed($this->googleUserId)) {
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
}
