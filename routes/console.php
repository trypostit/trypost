<?php

declare(strict_types=1);

use App\Console\Commands\Admin\SyncXQuota;
use App\Console\Commands\Admin\SyncYouTubeQuota;
use App\Console\Commands\Analytics\DispatchAccountDailyAnalytics;
use App\Console\Commands\Analytics\DispatchPublicationDiscovery;
use App\Console\Commands\Analytics\DispatchPublicationMetrics;
use App\Console\Commands\Analytics\ExpireYouTubeData;
use App\Console\Commands\Analytics\RankPostingStreaks;
use App\Console\Commands\Analytics\VerifyYouTubeData;
use App\Console\Commands\Billing\SyncChannelQuantity;
use App\Console\Commands\CheckSocialConnections;
use App\Console\Commands\CheckUpcomingPostConnections;
use App\Console\Commands\Inbox\DispatchInboxSync;
use App\Console\Commands\Inbox\PruneInbox;
use App\Console\Commands\ProcessScheduledPosts;
use App\Console\Commands\PruneExpiredPostHistoryCommand;
use App\Console\Commands\PruneTemporaryUploadsCommand;
use App\Console\Commands\PruneWebhookLogs;
use App\Console\Commands\ReconcileGoogleBusinessPosts;
use App\Console\Commands\RecoverStuckPosts;
use App\Console\Commands\RefreshExpiringTokens;
use App\Console\Commands\Repurpose\PollRepurposes;
use App\Console\Commands\ResolveTikTokVideoIds;
use App\Console\Commands\RssFeed\PollRssFeeds;
use App\Console\Commands\SyncPostHogLifecycleStages;
use App\Console\Commands\Wallet\CheckStaleWalletAutoTopUps;
use App\Console\Commands\Wallet\ReconcileWallets;
use App\Console\Commands\Wallet\WarnXPostsAtRisk;
use App\Enums\SocialAccount\Platform;
use App\Jobs\Analytics\FinalizeAccountDailySnapshots;
use App\Jobs\Inbox\SendInboxActivityEmails;
use App\Services\PostHogService;
use App\Support\Analytics\DiscoverySchedule;
use App\Support\Wallet\WalletBilling;
use Illuminate\Support\Facades\Schedule;
use Spatie\Activitylog\Commands\CleanActivitylogCommand;

Schedule::command(ProcessScheduledPosts::class)->everyMinute()->withoutOverlapping()->onOneServer();
Schedule::command(CheckSocialConnections::class)->daily()->withoutOverlapping()->onOneServer();
Schedule::command(CheckUpcomingPostConnections::class)->everyFifteenMinutes()->withoutOverlapping()->onOneServer();
Schedule::command(RefreshExpiringTokens::class)->everyFifteenMinutes()->withoutOverlapping()->onOneServer();
Schedule::command(RecoverStuckPosts::class)->everyThirtyMinutes()->withoutOverlapping()->onOneServer();
Schedule::command(ReconcileGoogleBusinessPosts::class)->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command(ResolveTikTokVideoIds::class)->everyFifteenMinutes()->withoutOverlapping()->onOneServer();
Schedule::command(PruneWebhookLogs::class)->daily()->withoutOverlapping()->onOneServer();
Schedule::command(CleanActivitylogCommand::class, ['--force' => true])->daily()->withoutOverlapping()->onOneServer();
Schedule::command(SyncYouTubeQuota::class)->hourly()->withoutOverlapping()->onOneServer();
Schedule::command(SyncXQuota::class)->everySixHours()->withoutOverlapping()->onOneServer();
Schedule::command(RankPostingStreaks::class)->daily()->withoutOverlapping()->onOneServer();
Schedule::command(PruneExpiredPostHistoryCommand::class)->daily()->withoutOverlapping()->onOneServer();
Schedule::command(PruneTemporaryUploadsCommand::class)->hourly()->withoutOverlapping()->onOneServer();
Schedule::command(ReconcileWallets::class)->hourly()->when(WalletBilling::isEnabled(...))->withoutOverlapping()->onOneServer();
Schedule::command(WarnXPostsAtRisk::class)->hourly()->when(WalletBilling::isEnabled(...))->withoutOverlapping()->onOneServer();
Schedule::command(CheckStaleWalletAutoTopUps::class)->hourly()->when(WalletBilling::isEnabled(...))->withoutOverlapping()->onOneServer();
Schedule::command(SyncChannelQuantity::class)->dailyAt('05:00')->timezone('UTC')->withoutOverlapping()->onOneServer();
Schedule::command(PollRepurposes::class)->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command(PollRssFeeds::class)->everyFiveMinutes()->withoutOverlapping()->onOneServer();
Schedule::command(DispatchInboxSync::class)->everyMinute()->withoutOverlapping()->onOneServer();
Schedule::command(PruneInbox::class)->dailyAt('03:30')->timezone('UTC')->withoutOverlapping()->onOneServer();
Schedule::job(new SendInboxActivityEmails)
    ->name('inbox:send-activity-emails')
    ->hourly()
    ->withoutOverlapping()
    ->onOneServer();
Schedule::command(SyncPostHogLifecycleStages::class)->hourly()->when(PostHogService::isEnabled(...))->withoutOverlapping()->onOneServer();
Schedule::command(DispatchAccountDailyAnalytics::class)
    ->dailyAt('02:00')
    ->timezone('UTC')
    ->withoutOverlapping()
    ->onOneServer();
Schedule::command(DispatchPublicationDiscovery::class, ['--except-platform' => Platform::X->value])
    ->cron(DiscoverySchedule::cron((int) config('trypost.analytics.discovery_interval_hours')))
    ->timezone('UTC')
    ->withoutOverlapping()
    ->onOneServer();
Schedule::command(DispatchPublicationDiscovery::class, ['--platform' => Platform::X->value])
    ->cron(DiscoverySchedule::cron((int) config('trypost.analytics.x_discovery_interval_hours')))
    ->timezone('UTC')
    ->withoutOverlapping()
    ->onOneServer();
Schedule::command(DispatchPublicationMetrics::class)
    ->dailyAt('03:00')
    ->timezone('UTC')
    ->withoutOverlapping()
    ->onOneServer();
Schedule::command(ExpireYouTubeData::class)
    ->dailyAt('04:00')
    ->timezone('UTC')
    ->withoutOverlapping()
    ->onOneServer();
Schedule::command(VerifyYouTubeData::class)
    ->dailyAt('04:30')
    ->timezone('UTC')
    ->withoutOverlapping()
    ->onOneServer();
Schedule::job(new FinalizeAccountDailySnapshots)
    ->name('analytics:finalize-account-daily')
    ->dailyAt('23:30')
    ->timezone('UTC')
    ->withoutOverlapping()
    ->onOneServer();
Schedule::job(new FinalizeAccountDailySnapshots(daysAgo: 1))
    ->name('analytics:finalize-account-daily-recovery')
    ->dailyAt('00:30')
    ->timezone('UTC')
    ->withoutOverlapping()
    ->onOneServer();
