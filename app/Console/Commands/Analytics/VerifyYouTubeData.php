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
#[Description('Queue the re-read of every stored video of YouTube channels not verified for 20 days')]
class VerifyYouTubeData extends Command
{
    public function handle(): int
    {
        SocialAccount::query()
            ->where('platform', Platform::YouTube)
            ->connected()
            ->usableByItsAccount()
            ->where(fn (Builder $due): Builder => $due
                ->whereNull('youtube_verified_at')
                ->orWhere('youtube_verified_at', '<=', now()->subDays(VerifyYouTubeChannel::VERIFY_AFTER_DAYS)))
            ->lazyById(100)
            ->each(fn (SocialAccount $channel) => VerifyYouTubeChannel::dispatch($channel->id));

        return self::SUCCESS;
    }
}
