<?php

declare(strict_types=1);

namespace App\Services\Inbox\Concerns;

use App\Services\Social\Concerns\HasSocialHttpClient;
use Illuminate\Http\Client\PendingRequest;

/**
 * Reads give up after the inbox's shorter timeout
 * (trypost.inbox.http_timeout_seconds), so one slow call cannot eat the
 * poll's budget. A send (a reply, a direct message) keeps the publishing
 * timeout, so a slow send that succeeds is never reported as failed and
 * posted twice by a retry.
 */
trait InboxHttpClient
{
    use HasSocialHttpClient;

    protected function readingHttp(): PendingRequest
    {
        return $this->socialHttp();
    }

    protected function sendingHttp(): PendingRequest
    {
        return $this->socialHttp()->timeout(self::SOCIAL_HTTP_TIMEOUT_SECONDS);
    }

    protected function socialHttpTimeout(): int
    {
        return (int) config('trypost.inbox.http_timeout_seconds');
    }
}
