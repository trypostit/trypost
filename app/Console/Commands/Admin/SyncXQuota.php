<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Enums\Admin\QuotaSource;
use App\Services\Admin\Quota\XQuotaReader;
use App\Support\Admin\Quota\QuotaSnapshot;
use Illuminate\Console\Command;
use Throwable;

class SyncXQuota extends Command
{
    protected $signature = 'quotas:sync-x';

    protected $description = 'Read the X spend for the admin';

    public function handle(XQuotaReader $reader): int
    {
        if (! $reader->isConfigured()) {
            return self::SUCCESS;
        }

        try {
            QuotaSnapshot::put(QuotaSource::X, $reader->read());
        } catch (Throwable $exception) {
            report($exception);
        }

        return self::SUCCESS;
    }
}
