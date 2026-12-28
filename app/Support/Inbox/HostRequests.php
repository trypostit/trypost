<?php

declare(strict_types=1);

namespace App\Support\Inbox;

use Illuminate\Container\Attributes\Scoped;
use Illuminate\Http\Client\Events\RequestSending;
use Illuminate\Support\Uri;

/**
 * Counts the requests an inbox poll sends to one host, so the poll spends
 * the per-host guard it shares with analytics once per request instead of
 * once per poll.
 */
#[Scoped]
final class HostRequests
{
    private ?string $host = null;

    private int $count = 0;

    public function count(string $host): void
    {
        $this->host = $host;
        $this->count = 0;
    }

    public function stop(): int
    {
        $this->host = null;

        return $this->count;
    }

    public function record(RequestSending $event): void
    {
        if (blank($this->host) || Uri::of($event->request->url())->host() !== $this->host) {
            return;
        }

        $this->count++;
    }
}
