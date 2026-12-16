<?php

declare(strict_types=1);

namespace App\Console\Commands\Admin;

use App\Enums\Admin\QuotaSource;
use App\Services\Admin\Quota\XQuotaReader;
use App\Services\Admin\Quota\YouTubeQuotaReader;
use App\Support\Admin\Quota\QuotaSnapshot;
use Illuminate\Console\Command;
use Throwable;

class SyncPlatformQuotas extends Command
{
    protected $signature = 'quotas:sync';

    protected $description = 'Read the YouTube quota and the X spend for the admin';

    public function handle(YouTubeQuotaReader $youtube, XQuotaReader $x): int
    {
        if ($youtube->isConfigured()) {
            $this->sync(QuotaSource::YouTube, fn (): array => $youtube->read());
        }

        if ($x->isConfigured()) {
            $this->sync(QuotaSource::X, fn (): array => $x->read());
        }

        return self::SUCCESS;
    }

    /**
     * @param  callable(): array<string, mixed>  $read
     */
    private function sync(QuotaSource $source, callable $read): void
    {
        try {
            QuotaSnapshot::put($source, $read());
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
