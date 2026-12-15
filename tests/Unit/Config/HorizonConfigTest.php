<?php

declare(strict_types=1);

use App\Dto\RemoteFile;
use App\Enums\Media\Type as MediaType;
use App\Enums\Wallet\ChargeOutcome;
use App\Jobs\Media\AdoptWorkspaceLibraryJob;
use App\Jobs\Media\ImportRemoteMedia;
use App\Jobs\RssFeed\FetchRssFeed;
use App\Jobs\RssFeed\FetchRssFeedItemImage;
use App\Jobs\Wallet\IssueWalletTopUpInvoice;
use App\Jobs\Wallet\ProcessWalletStripeEvent;
use App\Jobs\Wallet\SettleWalletCharge;
use App\Jobs\Wallet\TopUpWalletAutomatically;
use App\Models\WalletTransaction;

test('no horizon supervisor works the ai queue', function () {
    $queues = collect(config('horizon.defaults'))
        ->flatMap(fn (array $supervisor): array => (array) data_get($supervisor, 'queue', []))
        ->all();

    expect($queues)->not->toContain('ai')
        ->and(config('horizon.defaults'))->not->toHaveKey('ai-assistant');
});

test('rss feeds are worked only by their own supervisor', function () {
    $others = collect(config('horizon.defaults'))
        ->except('rss-feeds')
        ->flatMap(fn (array $supervisor): array => (array) data_get($supervisor, 'queue', []))
        ->all();

    expect(config('horizon.defaults.rss-feeds.queue'))->toBe(['rss-feeds'])
        ->and($others)->not->toContain('rss-feeds')
        ->and(config('horizon.environments.production.rss-feeds'))->toBeArray()
        ->and(config('horizon.environments.local.rss-feeds'))->toBeArray();
});

test('the rss-feeds supervisor outlives the jobs it runs', function () {
    $timeout = config('horizon.defaults.rss-feeds.timeout');

    expect($timeout)->toBeGreaterThan((new ReflectionClass(FetchRssFeed::class))->getProperty('timeout')->getDefaultValue())
        ->and($timeout)->toBeGreaterThan((new ReflectionClass(FetchRssFeedItemImage::class))->getProperty('timeout')->getDefaultValue());
});

test('media imports are worked only by their own supervisor', function () {
    $others = collect(config('horizon.defaults'))
        ->except('media-imports')
        ->flatMap(fn (array $supervisor): array => (array) data_get($supervisor, 'queue', []))
        ->all();

    expect(config('horizon.defaults.media-imports.queue'))->toBe([ImportRemoteMedia::QUEUE])
        ->and($others)->not->toContain(ImportRemoteMedia::QUEUE)
        ->and(config('horizon.environments.production.media-imports'))->toBeArray()
        ->and(config('horizon.environments.local.media-imports'))->toBeArray();
});

test('the media-imports supervisor outlives the import and redis never reserves it twice', function () {
    config()->set('queue.default', 'redis');
    $job = new ImportRemoteMedia('import', 'workspace', 'user', new RemoteFile('https://example.com/a.png', 'a.png'), MediaType::cases());

    expect($job->queue)->toBe(ImportRemoteMedia::QUEUE)
        ->and($job->timeout)->toBe((int) config('trypost.media_sources.import_timeout_seconds'))
        ->and($job->timeout)->toBeLessThan(config('horizon.defaults.media-imports.timeout'))
        ->and(config('horizon.defaults.media-imports.timeout'))->toBeLessThan(config('queue.connections.redis.retry_after'));
});

test('the import timeout stays below a short retry_after so the database queue never reserves it twice', function () {
    config()->set(['queue.default' => 'database', 'queue.connections.database.retry_after' => 90]);

    $job = new ImportRemoteMedia('import', 'workspace', 'user', new RemoteFile('https://example.com/a.png', 'a.png'), MediaType::cases());

    expect($job->timeout)->toBe(60)
        ->and($job->timeout)->toBeLessThan(config('queue.connections.database.retry_after'));
});

test('the library adoption is worked only by its own supervisor, which outlives the job', function () {
    $others = collect(config('horizon.defaults'))
        ->except('media-adoption')
        ->flatMap(fn (array $supervisor): array => (array) data_get($supervisor, 'queue', []))
        ->all();

    expect(config('horizon.defaults.media-adoption.queue'))->toBe([AdoptWorkspaceLibraryJob::QUEUE])
        ->and($others)->not->toContain(AdoptWorkspaceLibraryJob::QUEUE)
        ->and(config('horizon.defaults.media-adoption.timeout'))->toBeGreaterThan((new ReflectionClass(AdoptWorkspaceLibraryJob::class))->getProperty('timeout')->getDefaultValue())
        ->and(config('horizon.environments.production.media-adoption.maxProcesses'))->toBe(20)
        ->and(config('horizon.environments.local.media-adoption'))->toBeArray();
});

test('a supervisor works the wallet queue in production and local', function () {
    $supervisors = collect(config('horizon.defaults'))
        ->filter(fn (array $supervisor): bool => collect(data_get($supervisor, 'queue', []))->contains('wallet'))
        ->keys();

    expect($supervisors->all())->toBe(['wallet'])
        ->and(config('horizon.environments.production.wallet'))->toBeArray()
        ->and(config('horizon.environments.local.wallet'))->toBeArray();
});

test('the wallet supervisor outlives the wallet jobs it runs', function () {
    $timeout = config('horizon.defaults.wallet.timeout');

    expect($timeout)->toBeGreaterThan((new ReflectionClass(TopUpWalletAutomatically::class))->getProperty('timeout')->getDefaultValue())
        ->and($timeout)->toBeGreaterThan((new ReflectionClass(IssueWalletTopUpInvoice::class))->getProperty('timeout')->getDefaultValue());
});

test('the wallet supervisor tries each job once and leaves retries to the jobs that declare them', function () {
    expect(config('horizon.defaults.wallet.tries'))->toBe(1);
});

test('the stripe event job runs on the wallet queue', function () {
    $job = new ProcessWalletStripeEvent('charge.refunded', []);

    expect($job->queue)->toBe('wallet')
        ->and(config('horizon.defaults.wallet.timeout'))->toBeGreaterThan($job->timeout);
});

test('the settle job runs on the wallet queue and retries on its own', function () {
    $job = new SettleWalletCharge(WalletTransaction::factory()->make(), ChargeOutcome::Succeeded);

    expect($job->queue)->toBe('wallet')
        ->and($job->tries)->toBe(10)
        ->and($job->backoff())->toBe([10, 30, 60, 120, 300]);
});
