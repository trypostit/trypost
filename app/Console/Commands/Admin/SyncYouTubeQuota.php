<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Enums\Admin\QuotaSource;
use App\Services\Admin\Quota\YouTubeQuotaReader;
use App\Support\Admin\Quota\QuotaSnapshot;
use Illuminate\Console\Command;
use Throwable;

class SyncYouTubeQuota extends Command
{
    protected $signature = 'quotas:sync-youtube';

    protected $description = 'Read the YouTube quota for the admin';

    public function handle(YouTubeQuotaReader $reader): int
    {
        if (! $reader->isConfigured()) {
            return self::SUCCESS;
        }

        try {
            QuotaSnapshot::put(QuotaSource::YouTube, $reader->read());
        } catch (Throwable $exception) {
            report($exception);
        }

        return self::SUCCESS;
    }
}
