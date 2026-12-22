<?php

declare(strict_types=1);

namespace App\Console\Commands\Analytics;

use App\Enums\SocialAccount\Platform;
use App\Jobs\Analytics\VerifyYouTubeChannel;
use App\Models\SocialAccount;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

#[Signature('analytics:verify-youtube-data')]
#[Description('Queue the re-read of every stored video of YouTube channels whose data expires within 9 days')]
class VerifyYouTubeData extends Command
{
    public function handle(): int
    {
        SocialAccount::query()
            ->where('platform', Platform::YouTube)
            ->connected()
            ->with('workspace.account.subscriptions')
            ->where(fn (Builder $due): Builder => $due
                ->whereNull('stored_data_expires_at')
                ->orWhere('stored_data_expires_at', '<=', now()->addDays(VerifyYouTubeChannel::VERIFY_DAYS_BEFORE_EXPIRY)))
            ->lazyById(100)
            ->filter(fn (SocialAccount $channel): bool => $channel->isUsableByItsAccount())
            ->each(fn (SocialAccount $channel) => VerifyYouTubeChannel::dispatch($channel->id));

        return self::SUCCESS;
    }
}
