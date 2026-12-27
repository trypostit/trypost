<?php

declare(strict_types=1);

namespace App\Jobs\Inbox;

use App\Actions\Inbox\StoreInboxMedia;
use App\Jobs\Media\ImportRemoteMedia;
use App\Support\Inbox\HoldsInboxMedia;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\DeleteWhenMissingModels;
use Illuminate\Support\Arr;
use Throwable;

/**
 * Copies one inbox row's network files into storage, on the media imports
 * queue. An unreachable file is tried again after a delay; past the last
 * attempt, or when the job fails, what is left is marked unstored so it is
 * never queued again.
 */
#[DeleteWhenMissingModels]
class StoreInboxMediaJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    private const array RETRY_DELAYS = [60, 300];

    public int $tries = 3;

    public int $uniqueFor = 3600;

    public bool $failOnTimeout = true;

    public int $timeout;

    public function __construct(public HoldsInboxMedia&Model $target)
    {
        $this->onQueue(ImportRemoteMedia::QUEUE);
        $this->timeout = ImportRemoteMedia::timeoutSeconds();
    }

    public function uniqueId(): string
    {
        return "{$this->target->getMorphClass()}:{$this->target->getKey()}";
    }

    public function handle(): void
    {
        if (StoreInboxMedia::execute($this->target, $this->attempts() >= $this->tries, $this->timeout)) {
            $this->release(data_get(self::RETRY_DELAYS, $this->attempts() - 1, Arr::last(self::RETRY_DELAYS)));
        }
    }

    public function failed(?Throwable $exception): void
    {
        rescue(fn () => StoreInboxMedia::giveUp($this->target), report: false);
    }
}
