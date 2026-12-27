<?php

declare(strict_types=1);

namespace App\Console\Commands\Inbox;

use App\Jobs\Inbox\StoreInboxMediaJob;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Support\Inbox\HoldsInboxMedia;
use App\Support\Inbox\InboxMediaSlots;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;

class QueueInboxMediaStorage extends Command
{
    protected $signature = 'inbox:store-media';

    protected $description = 'Queue the copy of the inbox files still linked on their networks';

    private const int CHUNK = 500;

    public function handle(): int
    {
        $queued = 0;

        InboxMessage::query()->lazyById(self::CHUNK)->each(function (InboxMessage $message) use (&$queued): void {
            $queued += self::queue($message);
        });

        InboxConversation::query()->lazyById(self::CHUNK)->each(function (InboxConversation $conversation) use (&$queued): void {
            $queued += self::queue($conversation);
        });

        $this->info("Queued {$queued} inbox rows.");

        return self::SUCCESS;
    }

    private static function queue(HoldsInboxMedia&Model $row): int
    {
        if (blank(InboxMediaSlots::pendingLinks($row))) {
            return 0;
        }

        StoreInboxMediaJob::dispatch($row);

        return 1;
    }
}
