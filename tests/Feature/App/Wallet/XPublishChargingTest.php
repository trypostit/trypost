<?php

declare(strict_types=1);

use App\Actions\Post\RetryFailedPost;
use App\Actions\Post\RetryPostForUser;
use App\Actions\Wallet\ChargeWallet;
use App\Actions\Wallet\PriceUnpaidXPost;
use App\Actions\Wallet\ReconcileXCharges;
use App\Enums\Notification\Type;
use App\Enums\Post\PublishStatus;
use App\Enums\Post\RetryCheck;
use App\Enums\Post\RetryOutcome;
use App\Enums\Post\ScheduleAction;
use App\Enums\Post\Status as PostStatus;
use App\Enums\PostPlatform\ContentType;
use App\Enums\SocialAccount\Status as SocialAccountStatus;
use App\Enums\Wallet\ChargeOutcome;
use App\Enums\Wallet\Operation;
use App\Enums\Wallet\TransactionType;
use App\Exceptions\Social\ErrorCategory;
use App\Exceptions\Social\XPublishException;
use App\Jobs\Analytics\BootstrapAccountAnalytics;
use App\Jobs\PublishToSocialPlatform;
use App\Jobs\SendNotification;
use App\Jobs\Wallet\CheckWalletBalance;
use App\Jobs\Wallet\SendWalletPostsBlockedDigest;
use App\Jobs\Wallet\SettleWalletCharge;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Models\Workspace;
use App\Services\Media\MediaOptimizer;
use App\Services\Social\ConnectionVerifier;
use App\Services\Social\XPublisher;
use App\Support\Social\PublishCheckpoint;
use App\Support\Social\ThreadProgress;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request as GuzzleRequest;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

beforeEach(function (): void {
    Queue::fake([BootstrapAccountAnalytics::class, CheckWalletBalance::class]);

    $this->user = User::factory()->create();
    $this->workspace = Workspace::factory()->create(['user_id' => $this->user->id]);
    $this->channel = SocialAccount::factory()->x()->create([
        'workspace_id' => $this->workspace->id,
        'username' => 'testuser',
        'token_expires_at' => now()->addHours(2),
    ]);
    $this->post = Post::factory()->forAccount($this->channel)->create([
        'user_id' => $this->user->id,
        'content' => 'Hello from X!',
        'content_type' => ContentType::XPost,
        'scheduled_before_media_checks' => true,
    ]);
    $this->wallet = fundWalletThroughLedger($this->workspace->account->wallet, 10_000_000);

    $optimizer = Mockery::mock(MediaOptimizer::class);
    $optimizer->shouldReceive('optimizeImage')->andReturnUsing(function (string $tempFile): string {
        $optimized = tempnam(sys_get_temp_dir(), 'x_opt_');
        copy($tempFile, $optimized);

        return $optimized;
    });
    app()->instance(MediaOptimizer::class, $optimizer);
});

afterEach(fn () => expect(walletLedgerFailedChecks($this->wallet))->toBe([]));

/**
 * @param  list<int|Throwable>  $tweets
 */
function fakeXForCharging(array $tweets, int $metadataStatus = 200, bool $isMetadataUnanswered = false, ?Closure $whileUploading = null, ?Closure $whileSendingAltText = null, bool $isMediaExpired = false): ArrayObject
{
    $uploads = 0;
    $created = 0;
    $sent = new ArrayObject;

    Http::fake(function (Request $request) use (&$tweets, &$uploads, &$created, $metadataStatus, $isMetadataUnanswered, $whileUploading, $whileSendingAltText, $isMediaExpired, $sent) {
        if ($isMediaExpired && isXMediaStatusCheck($request)) {
            return Http::response(['errors' => [['message' => 'Not found']]], 404);
        }

        if (Str::contains($request->url(), '/media/metadata') && $isMetadataUnanswered) {
            throw new ConnectionException('Timed out');
        }

        if (Str::contains($request->url(), '/media/metadata')) {
            if (filled($whileSendingAltText)) {
                $whileSendingAltText();
            }

            return Http::response([], $metadataStatus);
        }

        if (Str::contains($request->url(), '/media/upload')) {
            $uploads++;

            $uploadAnswer = transform($whileUploading, fn (Closure $callback): mixed => $callback());

            if (filled($uploadAnswer)) {
                return $uploadAnswer;
            }

            return Http::response(['data' => ['id' => "uploaded-{$uploads}"]]);
        }

        if (Str::contains($request->url(), '/2/tweets')) {
            $sent->append($request->data());
            $next = array_shift($tweets) ?? 201;

            if ($next instanceof Throwable) {
                throw $next;
            }

            if (is_int($next) && $next >= 400) {
                return Http::response(['title' => 'Forbidden', 'detail' => 'Not allowed', 'status' => $next], $next);
            }

            $created++;

            return Http::response(['data' => ['id' => (string) (100 + $created)]], 201);
        }

        return Http::response(file_get_contents(base_path('tests/fixtures/1x1.png')), 200, ['Content-Type' => 'image/png']);
    });

    return $sent;
}

function isXMediaStatusCheck(Request $request): bool
{
    return $request->method() === 'GET' && Str::contains($request->url(), '/media/upload');
}

/**
 * @return Collection<int, Request>
 */
function xMediaUploads(): Collection
{
    return Http::recorded(fn (Request $request): bool => Str::contains($request->url(), '/media/upload') && ! isXMediaStatusCheck($request))
        ->map(fn (array $pair): Request => $pair[0]);
}

/**
 * @return Collection<int, Request>
 */
function sentXWrites(string $path): Collection
{
    return Http::recorded(fn (Request $request): bool => $request->method() === 'POST' && Str::contains($request->url(), $path))
        ->map(fn (array $pair): Request => $pair[0]);
}

function failForBalanceKeepingAltText(Post $post, Wallet $wallet, bool $isMediaExpired = false): void
{
    $post->update(['media' => [imageMedia('photo', 'a red bike')]]);
    $drainsBalance = true;
    fakeXForCharging([201], whileSendingAltText: function () use (&$drainsBalance, $wallet): void {
        if ($drainsBalance) {
            setWalletBalanceThroughLedger($wallet, 0);
        }
    }, isMediaExpired: $isMediaExpired);
    runPublishJob($post);
    $drainsBalance = false;
}

function curlFailure(int $errno): ConnectionException
{
    $previous = new ConnectException("cURL error {$errno}", new GuzzleRequest('POST', config('trypost.platforms.x.api').'/2/tweets'), null, ['errno' => $errno]);

    return new ConnectionException($previous->getMessage(), 0, $previous);
}

/**
 * @return Collection<int, WalletTransaction>
 */
function chargesOf(Post $post): Collection
{
    return WalletTransaction::query()
        ->where('type', TransactionType::Charge)
        ->where('chargeable_type', $post->getMorphClass())
        ->where('chargeable_id', $post->id)
        ->orderBy('id')
        ->get();
}

function runPublishJob(Post $post): void
{
    (new PublishToSocialPlatform($post->fresh()))->withFakeQueueInteractions()->handle();
}

test('a plain post is charged as a plain post', function (): void {
    fakeXForCharging([201]);

    runPublishJob($this->post);

    expect($this->post->fresh()->publish_status)->toBe(PublishStatus::Published)
        ->and(chargesOf($this->post)->pluck('operation')->all())->toBe([Operation::XPostCreate])
        ->and(chargesOf($this->post)->first()->settled_at)->not->toBeNull()
        ->and(chargesOf($this->post)->first()->x_post_id)->toBe('101')
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 15_000);
});

test('a post with a link X counts is charged as a post with a link', function (string $content): void {
    $this->post->update(['content' => $content]);
    fakeXForCharging([201]);

    runPublishJob($this->post);

    expect(chargesOf($this->post)->pluck('operation')->all())->toBe([Operation::XPostCreateWithLink])
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 200_000);
})->with([
    'with a scheme' => 'Read https://acme.com',
    'bare host' => 'Read acme.com',
]);

test('each request of a mixed thread is charged at its own price with its segment', function (): void {
    $this->post->update([
        'content' => 'Read https://acme.com',
        'media' => [imageMedia('root-1', 'a red bike'), imageMedia('root-2', 'a blue bike')],
        'meta' => ['thread_replies' => [
            ['text' => 'Second', 'media' => []],
            ['text' => '', 'media' => [imageMedia('reply-image')]],
            ['text' => 'Which one?', 'poll' => ['options' => ['Red', 'Blue'], 'duration_minutes' => 60]],
        ]],
    ]);
    fakeXForCharging([201, 201, 201, 201]);

    expect(app(PriceUnpaidXPost::class)->execute($this->post->fresh()))->toBe(255_000);

    (new XPublisher)->publish($this->post->fresh());

    expect(chargesOf($this->post)->map(fn (WalletTransaction $charge): array => [$charge->operation, $charge->segment])->all())->toBe([
        [Operation::XMediaMetadataCreate, 0],
        [Operation::XMediaMetadataCreate, 0],
        [Operation::XPostCreateWithLink, 0],
        [Operation::XPostCreate, 1],
        [Operation::XPostCreate, 2],
        [Operation::XPostCreate, 3],
    ])->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 255_000);
});

test('a reply poll whose question carries a link is charged as a post with a link', function (): void {
    $this->post->update(['meta' => ['thread_replies' => [
        ['text' => 'Seen www.acme.com?', 'poll' => ['options' => ['Yes', 'No'], 'duration_minutes' => 60]],
    ]]]);
    fakeXForCharging([201, 201]);

    (new XPublisher)->publish($this->post->fresh());

    expect(chargesOf($this->post)->pluck('operation')->all())->toBe([Operation::XPostCreate, Operation::XPostCreateWithLink]);
});

test('an image alt text is charged, and refunded when X refuses it while the post still goes out', function (int $metadataStatus, int $refundedMicros): void {
    $this->post->update(['media' => [imageMedia('photo', 'a red bike')]]);
    fakeXForCharging([201], $metadataStatus);

    runPublishJob($this->post);

    $altTextCharge = chargesOf($this->post)->firstWhere('operation', Operation::XMediaMetadataCreate);

    expect($this->post->fresh()->publish_status)->toBe(PublishStatus::Published)
        ->and($altTextCharge->amount_micros)->toBe(-5_000)
        ->and($altTextCharge->refundedMicros())->toBe($refundedMicros)
        ->and($altTextCharge->settled_at)->not->toBeNull();
})->with([
    'accepted' => [200, 0],
    'refused' => [400, 5_000],
]);

test('an alt text X never confirms stays charged while the post still goes out', function (int $metadataStatus, bool $isMetadataUnanswered): void {
    $this->post->update(['media' => [imageMedia('photo', 'a red bike')]]);
    fakeXForCharging([201], $metadataStatus, $isMetadataUnanswered);

    runPublishJob($this->post);

    $altTextCharge = chargesOf($this->post)->firstWhere('operation', Operation::XMediaMetadataCreate);

    expect($this->post->fresh()->publish_status)->toBe(PublishStatus::Published)
        ->and($altTextCharge->refundedMicros())->toBe(0)
        ->and($altTextCharge->settled_at)->toBeNull()
        ->and($altTextCharge->wentUnanswered())->toBeTrue();
})->with([
    'no answer' => [200, true],
    'server error' => [503, false],
    'timeout' => [408, false],
]);

test('a thread the balance cannot cover fails before anything is sent', function (): void {
    setWalletBalanceThroughLedger($this->wallet, 100_000);
    $this->post->update(['content' => 'Read https://acme.com', 'meta' => ['thread_replies' => ['Second', 'Third']]]);
    $sent = fakeXForCharging([201, 201, 201]);

    runPublishJob($this->post);

    $post = $this->post->fresh();

    expect($post->publish_status)->toBe(PublishStatus::Failed)
        ->and($post->status)->toBe(PostStatus::Failed)
        ->and(ErrorCategory::tryFromContext($post->error_context))->toBe(ErrorCategory::InsufficientBalance)
        ->and($post->error_message)->toBe(__('posts.errors.x.insufficient_balance'))
        ->and(chargesOf($this->post))->toBeEmpty()
        ->and($sent)->toHaveCount(0);
});

test('the balance check leaves out the segments already live', function (): void {
    $this->post->update(['meta' => ['thread_replies' => ['Second']]]);
    $this->post->forceFill(['error_context' => [ThreadProgress::KEY => [['hash' => 'root', 'id' => '100']]]])->save();
    setWalletBalanceThroughLedger($this->wallet, 15_000);
    fakeXForCharging([201]);

    $result = (new XPublisher)->publish($this->post->fresh());

    expect($result['thread_reply_ids'])->toBe(['101'])
        ->and(chargesOf($this->post))->toHaveCount(1)
        ->and(chargesOf($this->post)->first()->segment)->toBe(1);
});

test('a reply refused by X is refunded and nothing after it is charged', function (): void {
    $this->post->update(['meta' => ['thread_replies' => ['First', 'Second', 'Third']]]);
    fakeXForCharging([201, 201, 403]);

    runPublishJob($this->post);

    $charges = chargesOf($this->post);

    expect($charges->map(fn (WalletTransaction $charge): int => $charge->segment)->all())->toBe([0, 1, 2])
        ->and($charges->map->refundedMicros()->all())->toBe([0, 0, 15_000])
        ->and($charges->every(fn (WalletTransaction $charge): bool => filled($charge->settled_at)))->toBeTrue()
        ->and($this->post->fresh()->publish_status)->toBe(PublishStatus::Failed);
});

test('a refused create is refunded before the publisher moves on, while a success is settled on the queue', function (): void {
    Queue::fake([BootstrapAccountAnalytics::class, CheckWalletBalance::class, SettleWalletCharge::class]);
    $this->post->update(['meta' => ['thread_replies' => ['Second']]]);
    fakeXForCharging([201, 403]);

    runPublishJob($this->post);

    [$root, $reply] = chargesOf($this->post)->all();

    expect($reply->refundedMicros())->toBe(15_000)
        ->and($reply->fresh()->settled_at)->not->toBeNull()
        ->and($root->fresh()->settled_at)->toBeNull();
    Queue::assertPushed(SettleWalletCharge::class, fn (SettleWalletCharge $job): bool => $job->charge->is($root) && $job->outcome === ChargeOutcome::Succeeded);
    Queue::assertNotPushed(SettleWalletCharge::class, fn (SettleWalletCharge $job): bool => $job->outcome === ChargeOutcome::Failed);
});

test('the attempt after a refused create is charged again even when the queue has not run', function (): void {
    Queue::fake([BootstrapAccountAnalytics::class, CheckWalletBalance::class, SettleWalletCharge::class]);
    $verifier = Mockery::mock(ConnectionVerifier::class);
    $verifier->shouldReceive('verify')->once();
    app()->instance(ConnectionVerifier::class, $verifier);
    fakeXForCharging([401, 201]);

    runPublishJob($this->post);

    $charges = chargesOf($this->post);

    expect($this->post->fresh()->publish_status)->toBe(PublishStatus::Published)
        ->and($charges)->toHaveCount(2)
        ->and($charges->map->refundedMicros()->all())->toBe([15_000, 0])
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 15_000);
});

test('a create X never answers keeps its charge and blocks every later attempt', function (): void {
    $sent = fakeXForCharging([new ConnectionException('Timed out')]);

    runPublishJob($this->post);

    $post = $this->post->fresh();
    $charge = chargesOf($this->post)->sole();

    expect($post->publish_status)->toBe(PublishStatus::Failed)
        ->and($post->error_message)->toBe(__('posts.errors.x.post_unconfirmed'))
        ->and(ErrorCategory::tryFromContext($post->error_context))->toBe(ErrorCategory::Timeout)
        ->and(PublishCheckpoint::xPostIsUnconfirmed($post->error_context))->toBeTrue()
        ->and($charge->settled_at)->toBeNull()
        ->and($charge->refundedMicros())->toBe(0);

    expect(fn () => (new XPublisher)->publish($post))
        ->toThrow(XPublishException::class, __('posts.errors.x.post_unconfirmed'));
    expect($sent)->toHaveCount(1)
        ->and(chargesOf($this->post))->toHaveCount(1);
});

test('a create that never reached X is refunded and retried like any passing failure', function (int $errno): void {
    $sent = fakeXForCharging([curlFailure($errno), 201]);

    runPublishJob($this->post);

    $post = $this->post->fresh();
    $refused = chargesOf($this->post)->sole();

    expect($post->publish_status)->toBe(PublishStatus::Retrying)
        ->and($post->error_context)->not->toHaveKey(PublishCheckpoint::X_CREATE_PENDING)
        ->and($refused->refundedMicros())->toBe(15_000);

    runPublishJob($post);

    expect($this->post->fresh()->publish_status)->toBe(PublishStatus::Published)
        ->and($sent)->toHaveCount(2)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 15_000);
})->with([
    'host not resolved' => [CURLE_COULDNT_RESOLVE_HOST],
    'connection refused' => [CURLE_COULDNT_CONNECT],
]);

test('a create whose connection broke once it may have been sent keeps its charge and waits for a check on X', function (int $errno): void {
    fakeXForCharging([curlFailure($errno)]);

    runPublishJob($this->post);

    $post = $this->post->fresh();
    $charge = chargesOf($this->post)->sole();

    expect($post->error_message)->toBe(__('posts.errors.x.post_unconfirmed'))
        ->and(PublishCheckpoint::xPostIsUnconfirmed($post->error_context))->toBeTrue()
        ->and($charge->refundedMicros())->toBe(0);
})->with([
    'timed out' => [CURLE_OPERATION_TIMEDOUT],
    'connection reset' => [CURLE_RECV_ERROR],
]);

test('a retry without confirming the post is missing on X is not queued', function (): void {
    $sent = fakeXForCharging([new ConnectionException('Timed out')]);
    runPublishJob($this->post);

    expect(app(RetryFailedPost::class)->execute($this->post->fresh()))->toBe(RetryOutcome::AwaitsNetworkCheck)
        ->and($this->post->fresh()->publish_status)->toBe(PublishStatus::Failed)
        ->and($sent)->toHaveCount(1);
});

test('a confirmed retry of an unconfirmed create reuses its charge from an empty wallet', function (): void {
    $sent = fakeXForCharging([new ConnectionException('Timed out'), 201]);
    runPublishJob($this->post);
    setWalletBalanceThroughLedger($this->wallet, 0);

    expect(app(RetryFailedPost::class)->execute($this->post->fresh(), networkChecked: true))->toBe(RetryOutcome::Queued);

    $post = $this->post->fresh();
    $charge = chargesOf($this->post)->sole();

    expect($post->publish_status)->toBe(PublishStatus::Published)
        ->and($post->error_context)->not->toHaveKey(PublishCheckpoint::X_CREATE_PENDING)
        ->and($sent)->toHaveCount(2)
        ->and($charge->settled_at)->not->toBeNull()
        ->and($charge->refundedMicros())->toBe(0)
        ->and($this->wallet->fresh()->balance_micros)->toBe(0);
});

test('a confirmed retry of an unconfirmed reply reuses its charge from an empty wallet', function (): void {
    $this->post->update(['meta' => ['thread_replies' => ['First']]]);
    fakeXForCharging([201, new ConnectionException('Timed out'), 201]);
    runPublishJob($this->post);
    setWalletBalanceThroughLedger($this->wallet, 0);

    app(RetryFailedPost::class)->execute($this->post->fresh(), networkChecked: true);

    $replyCharge = chargesOf($this->post)->filter(fn (WalletTransaction $charge): bool => $charge->segment === 1)->sole();

    expect($this->post->fresh()->publish_status)->toBe(PublishStatus::Published)
        ->and($replyCharge->refundedMicros())->toBe(0);
});

test('a create confirmed missing is charged again once its text was edited', function (): void {
    fakeXForCharging([new ConnectionException('Timed out'), 201]);
    runPublishJob($this->post);
    $this->channel->update(['status' => SocialAccountStatus::TokenExpired]);
    app(RetryFailedPost::class)->execute($this->post->fresh(), networkChecked: true);
    $kept = chargesOf($this->post)->sole();
    $this->channel->update(['status' => SocialAccountStatus::Connected, 'token_expires_at' => now()->addHours(2)]);
    $this->post->update(['content' => 'Read https://acme.com']);
    setWalletBalanceThroughLedger($this->wallet, 100_000);

    app(RetryFailedPost::class)->execute($this->post->fresh());

    expect(ErrorCategory::tryFromContext($this->post->fresh()->error_context))->toBe(ErrorCategory::InsufficientBalance);

    setWalletBalanceThroughLedger($this->wallet, 10_000_000);

    app(RetryFailedPost::class)->execute($this->post->fresh());

    expect($this->post->fresh()->publish_status)->toBe(PublishStatus::Published)
        ->and(chargesOf($this->post)->pluck('operation')->all())->toBe([Operation::XPostCreate, Operation::XPostCreateWithLink])
        ->and($kept->fresh()->wasConfirmedMissing())->toBeTrue();
});

test('a create resent after a confirmed retry stays paid when the resend gets no answer and the post is deleted', function (): void {
    fakeXForCharging([new ConnectionException('Timed out'), new ConnectionException('Timed out')]);
    runPublishJob($this->post);
    app(RetryFailedPost::class)->execute($this->post->fresh(), networkChecked: true);
    $charge = chargesOf($this->post)->sole();
    $this->post->delete();

    $this->travel(2)->hours();
    app(ReconcileXCharges::class)->execute();

    expect($charge->fresh()->wasConfirmedMissing())->toBeTrue()
        ->and($charge->fresh()->wasResent())->toBeTrue()
        ->and($charge->fresh()->settled_at)->not->toBeNull()
        ->and($charge->refundedMicros())->toBe(0);
});

test('a create confirmed missing again after a resend X left unanswered is refunded once its post is deleted', function (): void {
    $sent = fakeXForCharging([new ConnectionException('Timed out'), new ConnectionException('Timed out')]);
    runPublishJob($this->post);
    app(RetryFailedPost::class)->execute($this->post->fresh(), networkChecked: true);
    $this->channel->update(['status' => SocialAccountStatus::TokenExpired]);
    app(RetryFailedPost::class)->execute($this->post->fresh(), networkChecked: true);
    $charge = chargesOf($this->post)->sole();
    $this->post->delete();

    $this->travel(2)->hours();
    app(ReconcileXCharges::class)->execute();

    expect($sent)->toHaveCount(2)
        ->and($charge->fresh()->wasConfirmedMissing())->toBeTrue()
        ->and($charge->fresh()->wasResent())->toBeFalse()
        ->and($charge->refundedMicros())->toBe(15_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000);
});

test('a create confirmed missing twice is paid once when the last retry sends it', function (): void {
    $sent = fakeXForCharging([new ConnectionException('Timed out'), new ConnectionException('Timed out'), 201]);
    runPublishJob($this->post);
    app(RetryFailedPost::class)->execute($this->post->fresh(), networkChecked: true);
    app(RetryFailedPost::class)->execute($this->post->fresh(), networkChecked: true);
    $charge = chargesOf($this->post)->sole();

    $this->travel(2)->hours();
    app(ReconcileXCharges::class)->execute();

    expect($this->post->fresh()->publish_status)->toBe(PublishStatus::Published)
        ->and($sent)->toHaveCount(3)
        ->and($charge->fresh()->wasResent())->toBeTrue()
        ->and($charge->refundedMicros())->toBe(0)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 15_000);
});

test('a create confirmed missing is refunded while its retry stops before sending it, and the next retry pays again', function (): void {
    fakeXForCharging([new ConnectionException('Timed out'), 201]);
    runPublishJob($this->post);
    $this->channel->update(['status' => SocialAccountStatus::TokenExpired]);
    app(RetryFailedPost::class)->execute($this->post->fresh(), networkChecked: true);
    $kept = chargesOf($this->post)->sole();

    $this->travel(2)->hours();
    app(ReconcileXCharges::class)->execute();

    expect($kept->refundedMicros())->toBe(15_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000);

    $this->channel->update(['status' => SocialAccountStatus::Connected, 'token_expires_at' => now()->addHours(2)]);
    app(RetryFailedPost::class)->execute($this->post->fresh());

    expect($this->post->fresh()->publish_status)->toBe(PublishStatus::Published)
        ->and(chargesOf($this->post)->map->refundedMicros()->all())->toBe([15_000, 0])
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 15_000);
});

test('a confirmed retry on a channel at its daily limit fails for the limit, sends nothing, and the kept charge is refunded', function (): void {
    $sent = fakeXForCharging([new ConnectionException('Timed out'), 201]);
    runPublishJob($this->post);
    config()->set('trypost.platforms.x.daily_post_limit', 1);
    Post::factory()->forAccount($this->channel)->published()->create(['submitted_at' => now()->subHour(), 'published_at' => now()->subHour()]);

    expect(app(RetryFailedPost::class)->execute($this->post->fresh(), networkChecked: true))->toBe(RetryOutcome::Queued);

    $post = $this->post->fresh();
    $kept = chargesOf($this->post)->sole();

    expect($post->status)->toBe(PostStatus::Failed)
        ->and(ErrorCategory::tryFromContext($post->error_context))->toBe(ErrorCategory::DailyLimit)
        ->and($post->isFailedForDailyLimit())->toBeTrue()
        ->and($sent)->toHaveCount(1)
        ->and($kept->refundedMicros())->toBe(0)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 15_000);

    $this->travel(2)->hours();
    app(ReconcileXCharges::class)->execute();

    expect($kept->refundedMicros())->toBe(15_000)
        ->and(chargesOf($this->post))->toHaveCount(1)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000);
});

test('a post X answered is never sent or charged again when the job dies before recording it', function (): void {
    $shouldWorkerDie = true;
    Post::updating(function (Post $post) use (&$shouldWorkerDie): void {
        if ($shouldWorkerDie && $post->publish_status === PublishStatus::Published) {
            throw new RuntimeException('Worker died');
        }
    });
    $sent = fakeXForCharging([201, 201]);

    runPublishJob($this->post);

    expect($this->post->fresh()->publish_status)->toBe(PublishStatus::Failed);

    $shouldWorkerDie = false;
    app(RetryFailedPost::class)->execute($this->post->fresh());

    expect($this->post->fresh()->publish_status)->toBe(PublishStatus::Published)
        ->and($this->post->fresh()->platform_post_id)->toBe('101')
        ->and($sent)->toHaveCount(1)
        ->and(chargesOf($this->post))->toHaveCount(1);
});

test('with the wallet off X publishes without touching the wallet', function (): void {
    config()->set('trypost.wallet.enabled', false);
    setWalletBalanceThroughLedger($this->wallet, 0);
    $this->post->update(['media' => [imageMedia('photo', 'a red bike')], 'meta' => ['thread_replies' => ['Second']]]);
    fakeXForCharging([201, 201]);
    $transactionIds = WalletTransaction::query()->pluck('id');

    runPublishJob($this->post);

    expect($this->post->fresh()->publish_status)->toBe(PublishStatus::Published)
        ->and(WalletTransaction::query()->pluck('id'))->toEqual($transactionIds);
});

test('with the wallet off an X create whose connection breaks fails as an unknown error and never waits for a check on X', function (): void {
    config()->set('trypost.wallet.enabled', false);
    fakeXForCharging([new ConnectionException('Timed out')]);
    $transactionIds = WalletTransaction::query()->pluck('id');

    runPublishJob($this->post);

    $post = $this->post->fresh();

    expect($post->publish_status)->toBe(PublishStatus::Failed)
        ->and(data_get($post->error_context, 'category'))->toBe(ErrorCategory::Unknown->value)
        ->and($post->error_context)->not->toHaveKey(PublishCheckpoint::X_CREATE_PENDING)
        ->and($post->error_message)->not->toBe(__('posts.errors.x.post_unconfirmed'))
        ->and(WalletTransaction::query()->pluck('id'))->toEqual($transactionIds);
});

test('a worker interrupted while an X create was in flight leaves the post waiting for a check on X', function (string $recovery): void {
    Queue::fake([BootstrapAccountAnalytics::class, CheckWalletBalance::class, PublishToSocialPlatform::class]);
    $this->post->forceFill([
        'status' => PostStatus::Publishing,
        'publish_status' => PublishStatus::Publishing,
        'updated_at' => now()->subHours(2),
        'publication_updated_at' => now()->subHours(2),
        'error_context' => [PublishCheckpoint::X_CREATE_PENDING => ['segment' => 0, 'hash' => 'root']],
    ])->save();

    if ($recovery === 'worker failure') {
        (new PublishToSocialPlatform($this->post))->failed(new RuntimeException('Worker timed out'));
    } else {
        $this->artisan('social:recover-stuck-posts')->assertSuccessful();
    }

    expect($this->post->fresh()->error_message)->toBe(__('posts.errors.x.post_unconfirmed'))
        ->and(app(RetryFailedPost::class)->execute($this->post->fresh()))->toBe(RetryOutcome::AwaitsNetworkCheck);
    Queue::assertNotPushed(PublishToSocialPlatform::class);
})->with(['worker failure', 'stale publication']);

test('a thread that runs out of funds midway keeps its live posts for the retry', function (): void {
    $this->post->update(['meta' => ['thread_replies' => ['Second', 'Third']]]);
    setWalletBalanceThroughLedger($this->wallet, 45_000);
    $sent = new ArrayObject;
    Http::fake([config('trypost.platforms.x.api').'/tweets' => function () use ($sent) {
        $sent->append(true);
        setWalletBalanceThroughLedger($this->wallet, 0);

        return Http::response(['data' => ['id' => (string) (100 + $sent->count())]], 201);
    }]);

    runPublishJob($this->post);

    $post = $this->post->fresh();

    expect($post->publish_status)->toBe(PublishStatus::Failed)
        ->and(ErrorCategory::tryFromContext($post->error_context))->toBe(ErrorCategory::InsufficientBalance)
        ->and($post->error_message)->toBe(__('posts.errors.thread_incomplete', ['published' => 1, 'total' => 3, 'error' => __('posts.errors.x.insufficient_balance')]))
        ->and(data_get($post->error_context, [ThreadProgress::KEY, 0, 'id']))->toBe('101')
        ->and($post->error_context)->not->toHaveKey(PublishCheckpoint::X_CREATE_PENDING)
        ->and($sent)->toHaveCount(1)
        ->and(chargesOf($this->post))->toHaveCount(1);
});

test('a create whose pending marker cannot be written is never charged or sent', function (): void {
    $sent = fakeXForCharging([201]);
    Post::updating(function (Post $post): void {
        if (Arr::has((array) $post->error_context, PublishCheckpoint::X_CREATE_PENDING)) {
            throw new RuntimeException('The marker could not be written.');
        }
    });

    runPublishJob($this->post);

    expect($this->post->fresh()->publish_status)->toBe(PublishStatus::Failed)
        ->and(chargesOf($this->post))->toBeEmpty()
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000)
        ->and($sent)->toHaveCount(0);
});

test('a create X answers with a server error or a timeout keeps its charge and waits for a check on X', function (int $status): void {
    fakeXForCharging([$status]);

    runPublishJob($this->post);

    $post = $this->post->fresh();
    $charge = chargesOf($this->post)->sole();

    expect($post->error_message)->toBe(__('posts.errors.x.post_unconfirmed'))
        ->and(PublishCheckpoint::xPostIsUnconfirmed($post->error_context))->toBeTrue()
        ->and($charge->settled_at)->toBeNull()
        ->and($charge->refundedMicros())->toBe(0);
})->with([503, 408]);

test('a live reply edited after the thread stopped is charged again at its new price', function (): void {
    $this->post->update(['meta' => ['thread_replies' => ['First', 'Second']]]);
    fakeXForCharging([201, 201, 403, 201, 201]);
    runPublishJob($this->post);

    $this->post->update(['meta' => ['thread_replies' => ['First, see https://acme.com', 'Second']]]);
    (new XPublisher)->publish($this->post->fresh());

    $charges = chargesOf($this->post);

    expect($charges->map(fn (WalletTransaction $charge): array => [$charge->segment, $charge->operation, $charge->refundedMicros()])->all())->toBe([
        [0, Operation::XPostCreate, 0],
        [1, Operation::XPostCreate, 0],
        [2, Operation::XPostCreate, 15_000],
        [1, Operation::XPostCreateWithLink, 0],
        [2, Operation::XPostCreate, 0],
    ]);
});

test('an alt text sent again after the create failed is charged again', function (): void {
    $this->post->update(['media' => [imageMedia('photo', 'a red bike')]]);
    fakeXForCharging([403, 201]);

    runPublishJob($this->post);
    (new XPublisher)->publish($this->post->fresh());

    $altTextCharges = chargesOf($this->post)->where('operation', Operation::XMediaMetadataCreate);

    expect($altTextCharges)->toHaveCount(2)
        ->and($altTextCharges->map->refundedMicros()->values()->all())->toBe([0, 0]);
});

test('a retry does not send or charge the alt text of an image X already has', function (): void {
    $this->post->update(['media' => [imageMedia('photo', 'a red bike')]]);
    fakeXForCharging([curlFailure(CURLE_COULDNT_CONNECT), 201]);
    runPublishJob($this->post);

    expect($this->post->fresh()->publish_status)->toBe(PublishStatus::Retrying);

    runPublishJob($this->post);

    $metadataRequests = Http::recorded(fn (Request $request): bool => Str::contains($request->url(), '/media/metadata'));

    expect($this->post->fresh()->publish_status)->toBe(PublishStatus::Published)
        ->and($metadataRequests)->toHaveCount(1)
        ->and(chargesOf($this->post)->where('operation', Operation::XMediaMetadataCreate))->toHaveCount(1);
});

test('retrying after a top-up neither uploads nor charges again the alt text X already has', function (): void {
    $this->post->update(['media' => [imageMedia('photo', 'a red bike')]]);
    $drainsBalance = true;
    fakeXForCharging([201], whileSendingAltText: function () use (&$drainsBalance): void {
        if ($drainsBalance) {
            setWalletBalanceThroughLedger($this->wallet, 0);
        }
    });
    runPublishJob($this->post);

    expect(ErrorCategory::tryFromContext($this->post->fresh()->error_context))->toBe(ErrorCategory::InsufficientBalance);

    $drainsBalance = false;
    setWalletBalanceThroughLedger($this->wallet, 10_000_000);
    app(RetryPostForUser::class)->execute($this->post->fresh());

    $metadataRequests = Http::recorded(fn (Request $request): bool => Str::contains($request->url(), '/media/metadata'));

    expect($this->post->fresh()->publish_status)->toBe(PublishStatus::Published)
        ->and($metadataRequests)->toHaveCount(1)
        ->and(xMediaUploads())->toHaveCount(1)
        ->and(chargesOf($this->post)->where('operation', Operation::XMediaMetadataCreate))->toHaveCount(1);
});

test('retrying after a top-up uploads and charges again the alt text of media X no longer has', function (): void {
    failForBalanceKeepingAltText($this->post, $this->wallet, isMediaExpired: true);

    expect(ErrorCategory::tryFromContext($this->post->fresh()->error_context))->toBe(ErrorCategory::InsufficientBalance)
        ->and(PublishCheckpoint::xMedia($this->post->fresh()->error_context))->toBe(['photo' => 'uploaded-1'])
        ->and(PublishCheckpoint::xAltTextKeys($this->post->fresh()->error_context))->toBe([PublishCheckpoint::xAltTextKey('uploaded-1', 'a red bike')]);

    setWalletBalanceThroughLedger($this->wallet, 10_000_000);
    app(RetryPostForUser::class)->execute($this->post->fresh());

    $metadataRequests = Http::recorded(fn (Request $request): bool => Str::contains($request->url(), '/media/metadata'))
        ->map(fn (array $pair): mixed => data_get($pair[0]->data(), 'id'));

    expect($this->post->fresh()->publish_status)->toBe(PublishStatus::Published)
        ->and(xMediaUploads())->toHaveCount(2)
        ->and($metadataRequests->values()->all())->toBe(['uploaded-1', 'uploaded-2'])
        ->and(chargesOf($this->post)->where('operation', Operation::XMediaMetadataCreate))->toHaveCount(2);
});

test('retrying with a balance that covers the create but not the alt text of media X no longer has is refused before anything is sent', function (): void {
    failForBalanceKeepingAltText($this->post, $this->wallet, isMediaExpired: true);

    setWalletBalanceThroughLedger($this->wallet, Operation::XPostCreate->priceMicros());

    expect(fn () => app(RetryPostForUser::class)->execute($this->post->fresh()))->toThrow(ValidationException::class);

    $post = $this->post->fresh();

    expect(ErrorCategory::tryFromContext($post->error_context))->toBe(ErrorCategory::InsufficientBalance)
        ->and(Http::recorded(fn (Request $request): bool => Str::contains($request->url(), '/2/tweets')))->toBeEmpty()
        ->and(xMediaUploads())->toHaveCount(1)
        ->and(chargesOf($this->post)->map->operation->all())->toBe([Operation::XMediaMetadataCreate])
        ->and($this->wallet->fresh()->balance_micros)->toBe(Operation::XPostCreate->priceMicros());
});

test('the unpaid cost counts again the alt text of media X may no longer have', function (): void {
    $this->post->update(['media' => [imageMedia('photo', 'a red bike'), imageMedia('drawing', 'a blue bike')]]);
    $this->post->writePublication(['error_context' => [
        PublishCheckpoint::X_MEDIA => ['photo' => 'media-1', 'drawing' => 'media-2'],
        PublishCheckpoint::X_ALT_TEXT => ['media-1'],
    ]]);

    expect(app(PriceUnpaidXPost::class)->execute($this->post->fresh()))
        ->toBe(Operation::XPostCreate->priceMicros() + Operation::XMediaMetadataCreate->costMicros(2));
});

test('an alt text the balance no longer covers is left out while the post it belongs to still goes out', function (): void {
    $this->post->update(['media' => [imageMedia('photo', 'a red bike')]]);
    $spendsBalanceWhileUploading = false;
    fakeXForCharging([new ConnectionException('Timed out'), 201], whileUploading: function () use (&$spendsBalanceWhileUploading): void {
        if ($spendsBalanceWhileUploading) {
            setWalletBalanceThroughLedger($this->wallet, 0);
        }
    });
    runPublishJob($this->post);
    setWalletBalanceThroughLedger($this->wallet, 5_000);
    $spendsBalanceWhileUploading = true;

    app(RetryFailedPost::class)->execute($this->post->fresh(), networkChecked: true);

    $metadataRequests = Http::recorded(fn (Request $request): bool => Str::contains($request->url(), '/media/metadata'));

    expect($this->post->fresh()->publish_status)->toBe(PublishStatus::Published)
        ->and(chargesOf($this->post)->where('operation', Operation::XMediaMetadataCreate))->toHaveCount(1)
        ->and($metadataRequests)->toHaveCount(1)
        ->and($this->wallet->fresh()->balance_micros)->toBe(0);
});

test('the alt text of a reply already live is not charged or sent again when the thread is published again', function (): void {
    $this->post->update(['meta' => ['thread_replies' => [
        ['text' => 'Second', 'media' => [imageMedia('reply-photo', 'a red bike')]],
        ['text' => 'Third', 'media' => []],
    ]]]);
    fakeXForCharging([201, 201, 403, 201]);
    runPublishJob($this->post);

    (new XPublisher)->publish($this->post->fresh());

    $metadataRequests = Http::recorded(fn (Request $request): bool => Str::contains($request->url(), '/media/metadata'));
    $altTextCharges = chargesOf($this->post)->where('operation', Operation::XMediaMetadataCreate);

    expect($altTextCharges)->toHaveCount(1)
        ->and($altTextCharges->first()->segment)->toBe(1)
        ->and($metadataRequests)->toHaveCount(1);
});

test('a blocked X post asks the wallet to top up', function (): void {
    setWalletBalanceThroughLedger($this->wallet, 0);
    fakeXForCharging([201]);

    runPublishJob($this->post);

    Queue::assertPushed(CheckWalletBalance::class, fn (CheckWalletBalance $job): bool => $job->wallet->is($this->wallet));
});

test('replies sent again under an edited reply are charged again', function (): void {
    $this->post->update(['meta' => ['thread_replies' => ['First', 'Second', 'Third']]]);
    fakeXForCharging([201, 201, 201, 403, 201, 201, 201]);
    runPublishJob($this->post);

    $this->post->update(['meta' => ['thread_replies' => ['First, edited', 'Second', 'Third']]]);
    (new XPublisher)->publish($this->post->fresh());

    $secondReplyCharges = chargesOf($this->post)->filter(fn (WalletTransaction $charge): bool => $charge->segment === 2);

    expect($secondReplyCharges)->toHaveCount(2)
        ->and($secondReplyCharges->map->refundedMicros()->values()->all())->toBe([0, 0])
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 6 * 15_000);
});

test('a reply edited back to a text already live under the same post is charged again and only that charge is refunded', function (): void {
    $this->post->update(['meta' => ['thread_replies' => ['First', 'Second', 'Third']]]);
    fakeXForCharging([201, 201, 201, 403, 201, 403, 403]);
    runPublishJob($this->post);

    $this->post->update(['meta' => ['thread_replies' => ['First', 'Second, edited', 'Third']]]);
    rescue(fn () => (new XPublisher)->publish($this->post->fresh()), report: false);

    $this->post->update(['meta' => ['thread_replies' => ['First', 'Second', 'Third']]]);
    rescue(fn () => (new XPublisher)->publish($this->post->fresh()), report: false);

    $secondReplyCharges = chargesOf($this->post)->filter(fn (WalletTransaction $charge): bool => $charge->segment === 2);

    expect($secondReplyCharges->map->refundedMicros()->values()->all())->toBe([0, 0, 15_000]);
});

test('a reply sent again under new text that X never answers waits for a check on X, although its old text is still checkpointed', function (): void {
    $this->post->update(['meta' => ['thread_replies' => ['First', 'Second']]]);
    $sent = fakeXForCharging([201, 201, 403, new ConnectionException('Timed out')]);
    runPublishJob($this->post);

    $this->post->update(['meta' => ['thread_replies' => ['First, edited', 'Second']]]);
    app(RetryFailedPost::class)->execute($this->post->fresh());

    $post = $this->post->fresh();

    expect(data_get($post->error_context, [ThreadProgress::KEY, 1, 'id']))->toBe('102')
        ->and(app(RetryFailedPost::class)->check($post))->toBe(RetryCheck::XPost)
        ->and(app(RetryFailedPost::class)->execute($post))->not->toBe(RetryOutcome::Queued)
        ->and($sent)->toHaveCount(4);
});

test('an ordinary retry after a confirmed retry keeps reusing the kept charge', function (): void {
    $this->post->update(['meta' => ['thread_replies' => ['First']]]);
    fakeXForCharging([new ConnectionException('Timed out'), 201, 201]);
    runPublishJob($this->post);
    setWalletBalanceThroughLedger($this->wallet, 0);

    app(RetryFailedPost::class)->execute($this->post->fresh(), networkChecked: true);
    setWalletBalanceThroughLedger($this->wallet, 10_000_000);

    expect(app(RetryFailedPost::class)->execute($this->post->fresh()))->toBe(RetryOutcome::Queued)
        ->and($this->post->fresh()->publish_status)->toBe(PublishStatus::Published)
        ->and(chargesOf($this->post)->filter(fn (WalletTransaction $charge): bool => $charge->segment === 0))->toHaveCount(1);
});

test('a retry of a post whose first create X never confirmed starts over', function (): void {
    fakeXForCharging([new ConnectionException('Timed out')]);
    runPublishJob($this->post);

    expect(app(RetryFailedPost::class)->resumesRemotePublish($this->post->fresh()))->toBeFalse();
});

test('a create X accepts without returning its id keeps its charge and waits for a check on X', function (): void {
    $this->post->update(['meta' => ['thread_replies' => ['First']]]);
    Http::fake([config('trypost.platforms.x.api').'/tweets' => Http::response(['data' => []], 201)]);

    runPublishJob($this->post);

    $post = $this->post->fresh();

    expect($post->publish_status)->toBe(PublishStatus::Failed)
        ->and($post->error_message)->toBe(__('posts.errors.x.post_unconfirmed'))
        ->and(PublishCheckpoint::xPostIsUnconfirmed($post->error_context))->toBeTrue()
        ->and(chargesOf($this->post)->sole()->refundedMicros())->toBe(0);
    Http::assertSentCount(1);
});

test('a create X refuses is refunded in place and the next attempt pays once more', function (int $status): void {
    fakeXForCharging([$status, 201]);

    runPublishJob($this->post);

    $refused = chargesOf($this->post)->sole();

    expect($this->post->fresh()->publish_status)->not->toBe(PublishStatus::Published)
        ->and($refused->refundedMicros())->toBe(15_000)
        ->and($refused->settled_at)->not->toBeNull()
        ->and($this->post->fresh()->error_context)->not->toHaveKey(PublishCheckpoint::X_CREATE_PENDING)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000);

    (new XPublisher)->publish($this->post->fresh());

    expect(chargesOf($this->post)->map(fn (WalletTransaction $charge): array => [$charge->attempt, $charge->refundedMicros()])->all())->toBe([[1, 15_000], [2, 0]])
        ->and(sentXWrites('/2/tweets'))->toHaveCount(2)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 15_000);
})->with([
    'duplicate content' => 400,
    'forbidden' => 403,
    'not found' => 404,
]);

test('a create X rate-limits is sent again under its one charge, which is refunded only when X never takes it', function (array $answers, int $refundedMicros): void {
    Sleep::fake();
    $sent = fakeXForCharging($answers);

    runPublishJob($this->post);

    $charge = chargesOf($this->post)->sole();

    expect($sent)->toHaveCount(count($answers))
        ->and($charge->refundedMicros())->toBe($refundedMicros)
        ->and($charge->settled_at)->not->toBeNull()
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 15_000 + $refundedMicros);
})->with([
    'taken after a rate limit' => [[429, 201], 0],
    'rate limited every time' => [[429, 429, 429], 15_000],
]);

test('a create answer whose body cannot be read is settled by its status', function (int $status, int $refundedMicros, bool $isUnconfirmed): void {
    Http::fake([config('trypost.platforms.x.api').'/tweets' => Http::response('<html>Bad gateway</html>', $status, ['Content-Type' => 'text/html'])]);

    runPublishJob($this->post);

    $charge = chargesOf($this->post)->sole();

    expect($charge->refundedMicros())->toBe($refundedMicros)
        ->and(PublishCheckpoint::xPostIsUnconfirmed($this->post->fresh()->error_context))->toBe($isUnconfirmed)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 15_000 + $refundedMicros);
})->with([
    'accepted' => [201, 0, true],
    'refused' => [400, 15_000, false],
    'server error' => [502, 0, true],
]);

test('a reply X leaves unanswered keeps its charge, and the confirmed retry sends only that reply without paying again', function (Closure $answer): void {
    $this->post->update(['meta' => ['thread_replies' => ['First']]]);
    $sent = fakeXForCharging([201, $answer(), 201]);

    runPublishJob($this->post);

    [$root, $reply] = chargesOf($this->post)->all();

    expect($root->fresh()->settled_at)->not->toBeNull()
        ->and($reply->fresh()->settled_at)->toBeNull()
        ->and($reply->fresh()->wentUnanswered())->toBeTrue()
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 30_000);

    app(RetryFailedPost::class)->execute($this->post->fresh(), networkChecked: true);

    expect($this->post->fresh()->publish_status)->toBe(PublishStatus::Published)
        ->and($sent)->toHaveCount(3)
        ->and(chargesOf($this->post))->toHaveCount(2)
        ->and($reply->fresh()->settled_at)->not->toBeNull()
        ->and($reply->fresh()->refundedMicros())->toBe(0)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 30_000);
})->with([
    'server error' => [fn (): int => 503],
    'timeout' => [fn (): int => 408],
    'no answer' => [fn (): ConnectionException => new ConnectionException('Timed out')],
]);

test('a reply that never reached X is refunded and the job retry sends only that reply', function (): void {
    $this->post->update(['meta' => ['thread_replies' => ['First']]]);
    $sent = fakeXForCharging([201, curlFailure(CURLE_COULDNT_RESOLVE_HOST), 201]);

    runPublishJob($this->post);

    expect($this->post->fresh()->publish_status)->toBe(PublishStatus::Retrying);

    runPublishJob($this->post);

    expect($this->post->fresh()->publish_status)->toBe(PublishStatus::Published)
        ->and($sent)->toHaveCount(3)
        ->and(chargesOf($this->post)->map(fn (WalletTransaction $charge): array => [$charge->segment, $charge->refundedMicros()])->all())->toBe([[0, 0], [1, 15_000], [1, 0]])
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 30_000);
});

test('a media upload X refuses is never charged, and every alt text sent is paid once', function (): void {
    $this->post->update(['media' => [imageMedia('photo', 'a red bike'), imageMedia('drawing', 'a blue bike')]]);
    $uploadAttempts = 0;
    fakeXForCharging([201], whileUploading: function () use (&$uploadAttempts) {
        $uploadAttempts++;

        if ($uploadAttempts === 2) {
            return Http::response(['title' => 'Service Unavailable'], 503);
        }

        return null;
    });

    runPublishJob($this->post);

    expect($this->post->fresh()->publish_status)->not->toBe(PublishStatus::Published)
        ->and(chargesOf($this->post)->pluck('operation')->all())->toBe([Operation::XMediaMetadataCreate])
        ->and(sentXWrites('/2/tweets'))->toBeEmpty();

    (new XPublisher)->publish($this->post->fresh());

    $altTextCharges = chargesOf($this->post)->where('operation', Operation::XMediaMetadataCreate);

    expect($altTextCharges)->toHaveCount(sentXWrites('/media/metadata')->count())
        ->and($altTextCharges->map->refundedMicros()->unique()->values()->all())->toBe([0])
        ->and(chargesOf($this->post)->filter(fn (WalletTransaction $charge): bool => $charge->operation->isXPostCreate()))->toHaveCount(1)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 15_000 - $altTextCharges->count() * 5_000);
});

test('a poll X refuses is refunded and the poll it publishes is paid once', function (): void {
    $this->post->update(['content' => 'Which one?', 'content_type' => ContentType::XPoll, 'meta' => ['poll' => ['options' => ['Red', 'Blue'], 'duration_minutes' => 60]]]);
    fakeXForCharging([403, 201]);

    runPublishJob($this->post);
    (new XPublisher)->publish($this->post->fresh());

    expect(data_get(sentXWrites('/2/tweets')->last()->data(), 'poll.options'))->toBe(['Red', 'Blue'])
        ->and(chargesOf($this->post)->map(fn (WalletTransaction $charge): array => [$charge->operation, $charge->refundedMicros()])->all())->toBe([
            [Operation::XPostCreate, 15_000],
            [Operation::XPostCreate, 0],
        ])
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 15_000);
});

test('a balance of exactly the post\'s cost publishes it down to zero, and a micro-dollar less sends nothing', function (int $balanceMicros, bool $isPublished): void {
    $this->post->update(['media' => [imageMedia('photo', 'a red bike')], 'meta' => ['thread_replies' => ['Second']]]);
    setWalletBalanceThroughLedger($this->wallet, $balanceMicros);
    $sent = fakeXForCharging([201, 201]);

    runPublishJob($this->post);

    expect($this->post->fresh()->publish_status === PublishStatus::Published)->toBe($isPublished)
        ->and($sent)->toHaveCount($isPublished ? 2 : 0)
        ->and(chargesOf($this->post))->toHaveCount($isPublished ? 3 : 0)
        ->and($this->wallet->fresh()->balance_micros)->toBe($isPublished ? 0 : $balanceMicros);
})->with([
    'exactly the cost' => [35_000, true],
    'one micro-dollar short' => [34_999, false],
]);

test('a thread that ran out of funds midway is resumed by the user\'s retry after a top-up, each post paid once', function (): void {
    $this->post->update(['meta' => ['thread_replies' => ['Second', 'Third']]]);
    setWalletBalanceThroughLedger($this->wallet, 45_000);
    $sent = new ArrayObject;
    Http::fake([config('trypost.platforms.x.api').'/tweets' => function () use ($sent) {
        $sent->append(true);

        if ($sent->count() === 1) {
            app(ChargeWallet::class)->execute($this->workspace->account, Operation::XPostRead, 6, $this->channel, $this->workspace);
        }

        return Http::response(['data' => ['id' => (string) (100 + $sent->count())]], 201);
    }]);

    runPublishJob($this->post);

    expect(ErrorCategory::tryFromContext($this->post->fresh()->error_context))->toBe(ErrorCategory::InsufficientBalance)
        ->and($sent)->toHaveCount(1)
        ->and($this->wallet->fresh()->balance_micros)->toBe(0);

    creditWallet($this->wallet, 10_000_000);
    app(RetryPostForUser::class)->execute($this->post->fresh());

    expect($this->post->fresh()->publish_status)->toBe(PublishStatus::Published)
        ->and($sent)->toHaveCount(3)
        ->and(chargesOf($this->post)->map(fn (WalletTransaction $charge): array => [$charge->segment, $charge->refundedMicros()])->all())->toBe([[0, 0], [1, 0], [2, 0]])
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 30_000);
});

test('an alt text whose request never left for X is refunded, like a create that never reached X', function (int $errno): void {
    $this->post->update(['media' => [imageMedia('photo', 'a red bike')]]);
    fakeXForCharging([201], whileSendingAltText: fn () => throw curlFailure($errno));

    runPublishJob($this->post);

    $altTextCharge = chargesOf($this->post)->firstWhere('operation', Operation::XMediaMetadataCreate);

    expect($this->post->fresh()->publish_status)->toBe(PublishStatus::Published)
        ->and($altTextCharge->refundedMicros())->toBe(5_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 15_000);
})->with([
    'host not resolved' => [CURLE_COULDNT_RESOLVE_HOST],
    'connection refused' => [CURLE_COULDNT_CONNECT],
]);

test('an X post blocked by the daily limit sends and charges nothing', function (): void {
    Queue::fake([BootstrapAccountAnalytics::class, CheckWalletBalance::class, SendNotification::class, SendWalletPostsBlockedDigest::class]);
    config()->set('trypost.platforms.x.daily_post_limit', 1);
    Post::factory()->forAccount($this->channel)->published()->create(['submitted_at' => now()->subHour(), 'published_at' => now()->subHour()]);
    $this->workspace->members()->attach($this->user->id, membershipPivot('admin'));
    $transactions = WalletTransaction::query()->count();
    fakeXForCharging([201]);

    runPublishJob($this->post);

    expect(ErrorCategory::tryFromContext($this->post->fresh()->error_context))->toBe(ErrorCategory::DailyLimit)
        ->and(sentXWrites('/2/tweets'))->toBeEmpty()
        ->and(chargesOf($this->post))->toBeEmpty()
        ->and(WalletTransaction::query()->count())->toBe($transactions)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000);
    Queue::assertPushed(SendNotification::class, fn (SendNotification $job): bool => $job->type === Type::PostFailed);
    Queue::assertNotPushed(SendWalletPostsBlockedDigest::class);
});

test('Publish now on a post failed for the daily limit after a balance block reuses its media and paid alt text', function (): void {
    failForBalanceKeepingAltText($this->post, $this->wallet);
    setWalletBalanceThroughLedger($this->wallet, 10_000_000);
    config()->set('trypost.platforms.x.daily_post_limit', 1);
    $sent = Post::factory()->forAccount($this->channel)->published()->create(['submitted_at' => now()->subHour(), 'published_at' => now()->subHour()]);
    app(RetryPostForUser::class)->execute($this->post->fresh());

    expect($this->post->fresh()->isFailedForDailyLimit())->toBeTrue();

    $sent->forceFill(['submitted_at' => now()->subDays(2), 'published_at' => now()->subDays(2)])->save();
    $this->workspace->members()->attach($this->user->id, membershipPivot('admin'));
    $this->user->update(['current_workspace_id' => $this->workspace->id]);
    subscribeAccount($this->workspace->account);

    $this->actingAs($this->user)
        ->put(route('app.posts.schedule.update', $this->post), ['action' => ScheduleAction::PublishNow->value])
        ->assertSessionHasNoErrors();

    expect($this->post->fresh()->publish_status)->toBe(PublishStatus::Published)
        ->and(xMediaUploads())->toHaveCount(1)
        ->and(chargesOf($this->post)->where('operation', Operation::XMediaMetadataCreate))->toHaveCount(1)
        ->and(chargesOf($this->post)->whereIn('operation', [Operation::XPostCreate, Operation::XPostCreateWithLink]))->toHaveCount(1)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - Operation::XPostCreate->priceMicros());
});

test('Publish now on a post failed for the daily limit sends and charges the alt text edited since, on the media X already has', function (): void {
    failForBalanceKeepingAltText($this->post, $this->wallet);
    setWalletBalanceThroughLedger($this->wallet, 10_000_000);
    config()->set('trypost.platforms.x.daily_post_limit', 1);
    $sent = Post::factory()->forAccount($this->channel)->published()->create(['submitted_at' => now()->subHour(), 'published_at' => now()->subHour()]);
    app(RetryPostForUser::class)->execute($this->post->fresh());

    expect($this->post->fresh()->isFailedForDailyLimit())->toBeTrue();

    $sent->forceFill(['submitted_at' => now()->subDays(2), 'published_at' => now()->subDays(2)])->save();
    $this->workspace->members()->attach($this->user->id, membershipPivot('admin'));
    $this->user->update(['current_workspace_id' => $this->workspace->id]);
    subscribeAccount($this->workspace->account);
    $this->post->update(['media' => [imageMedia('photo', 'a blue bike')]]);

    $this->actingAs($this->user)
        ->put(route('app.posts.schedule.update', $this->post), ['action' => ScheduleAction::PublishNow->value])
        ->assertSessionHasNoErrors();

    $altTexts = Http::recorded(fn (Request $request): bool => Str::contains($request->url(), '/media/metadata'))
        ->map(fn (array $pair): array => [data_get($pair[0]->data(), 'id'), data_get($pair[0]->data(), 'metadata.alt_text.text')]);

    expect($this->post->fresh()->publish_status)->toBe(PublishStatus::Published)
        ->and(xMediaUploads())->toHaveCount(1)
        ->and($altTexts->values()->all())->toBe([['uploaded-1', 'a red bike'], ['uploaded-1', 'a blue bike']])
        ->and(chargesOf($this->post)->where('operation', Operation::XMediaMetadataCreate))->toHaveCount(2)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - Operation::XPostCreate->priceMicros() - Operation::XMediaMetadataCreate->priceMicros());
});

test('an admin retry of a post failed for the daily limit after a balance block reuses its media and paid alt text', function (): void {
    failForBalanceKeepingAltText($this->post, $this->wallet);
    setWalletBalanceThroughLedger($this->wallet, 10_000_000);
    config()->set('trypost.platforms.x.daily_post_limit', 1);
    $sent = Post::factory()->forAccount($this->channel)->published()->create(['submitted_at' => now()->subHour(), 'published_at' => now()->subHour()]);
    app(RetryPostForUser::class)->execute($this->post->fresh());

    expect($this->post->fresh()->isFailedForDailyLimit())->toBeTrue();

    $sent->forceFill(['submitted_at' => now()->subDays(2), 'published_at' => now()->subDays(2)])->save();

    expect(app(RetryFailedPost::class)->execute($this->post->fresh()))->toBe(RetryOutcome::Queued)
        ->and($this->post->fresh()->publish_status)->toBe(PublishStatus::Published)
        ->and(xMediaUploads())->toHaveCount(1)
        ->and(chargesOf($this->post)->where('operation', Operation::XMediaMetadataCreate))->toHaveCount(1)
        ->and(chargesOf($this->post)->whereIn('operation', [Operation::XPostCreate, Operation::XPostCreateWithLink]))->toHaveCount(1)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - Operation::XPostCreate->priceMicros());
});
