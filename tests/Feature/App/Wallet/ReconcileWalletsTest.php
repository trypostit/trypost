<?php

declare(strict_types=1);

use App\Actions\Post\RetryFailedPost;
use App\Actions\Wallet\ChargeWallet;
use App\Actions\Wallet\ReconcileXCharges;
use App\Actions\Wallet\SettleWalletCharge as SettleWalletChargeAction;
use App\Actions\Wallet\VerifyWalletLedger;
use App\Enums\Inbox\ConversationKind;
use App\Enums\Post\PublishStatus;
use App\Enums\Post\RetryOutcome;
use App\Enums\Post\Status as PostStatus;
use App\Enums\Wallet\ChargeOutcome;
use App\Enums\Wallet\Operation;
use App\Enums\Wallet\TransactionType;
use App\Jobs\PublishToSocialPlatform;
use App\Jobs\Wallet\CheckWalletBalance;
use App\Jobs\Wallet\SettleWalletCharge;
use App\Models\InboxConversation;
use App\Models\InboxMessage;
use App\Models\Post;
use App\Models\SocialAccount;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Services\Social\ContentSanitizer;
use App\Support\Social\PublishCheckpoint;
use App\Support\Social\ThreadProgress;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

beforeEach(function (): void {
    Queue::fake([CheckWalletBalance::class, PublishToSocialPlatform::class]);

    $this->now = CarbonImmutable::now('UTC')->startOfHour()->addMinutes(50);
    $this->travelTo($this->now->subDays(2));

    $this->channel = SocialAccount::factory()->x()->create();
    $this->wallet = Wallet::factory()->create(['account_id' => $this->channel->workspace->account_id]);
    creditWallet($this->wallet, 10_000_000);

    $this->travelTo($this->now);
});

function xCreateChargeAt(CarbonImmutable $at, Post $post, int $segment = 0, ?string $key = null, Operation $operation = Operation::XPostCreate): WalletTransaction
{
    test()->travelTo($at);
    $suffix = Str::random(8);

    $charge = app(ChargeWallet::class)->execute(
        $post->workspace->account,
        $operation,
        1,
        $post,
        $post->workspace,
        idempotencyKey: $key ?? "x-post:{$post->id}:{$segment}:{$suffix}",
        segment: $segment,
    );

    test()->travelTo(test()->now);

    return $charge;
}

function refundedXCreateChargeAt(CarbonImmutable $at, Post $post, int $segment = 0): void
{
    SettleWalletCharge::dispatchSync(xCreateChargeAt($at, $post, $segment), ChargeOutcome::Failed);
}

function reconcileNow(): array
{
    test()->travelTo(test()->now);

    return app(ReconcileXCharges::class)->execute();
}

function retryConfirmingCreateMissing(Post $post, string $key): Post
{
    $post->update(['error_context' => [PublishCheckpoint::X_CREATE_PENDING => ['segment' => 0, 'hash' => 'sent', 'key' => $key]]]);

    app(RetryFailedPost::class)->execute($post->fresh(), networkChecked: true);

    return $post->refresh();
}

function confirmCreateMissing(Post $post, string $key): void
{
    retryConfirmingCreateMissing($post, $key)->update(['error_context' => null]);
}

function keepConfirmedMissingMarker(Post $post, string $key): void
{
    retryConfirmingCreateMissing($post, $key)->update(['status' => PostStatus::Failed]);
    $post->writePublication(['publish_status' => PublishStatus::Failed]);
}

function failedXPost(SocialAccount $account, array $errorContext = []): Post
{
    return Post::factory()->forAccount($account)->failed()->create(['error_context' => $errorContext]);
}

test('an unsettled create whose post went out is settled with its X post id', function (): void {
    $post = Post::factory()->forAccount($this->channel)->published()->create(['platform_post_id' => '1900']);
    $charge = xCreateChargeAt($this->now->subMinutes(70), $post);

    expect(reconcileNow())->toBe(['settled' => 1, 'refunded' => 0, 'charged' => 0])
        ->and($charge->fresh()->settled_at)->not->toBeNull()
        ->and($charge->fresh()->x_post_id)->toBe('1900')
        ->and($charge->refunds()->count())->toBe(0)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 15_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('an unsettled reply create is settled from the thread checkpoint of a thread that stopped', function (): void {
    $post = failedXPost($this->channel, [ThreadProgress::KEY => [['hash' => 'a', 'id' => '1900'], ['hash' => 'b', 'id' => '1901']]]);
    $charge = xCreateChargeAt($this->now->subMinutes(70), $post, segment: 1);

    reconcileNow();

    expect($charge->fresh()->x_post_id)->toBe('1901')
        ->and($charge->refunds()->count())->toBe(0);
});

test('an unsettled create whose segment never went out and that no pending marker holds is refunded in full', function (): void {
    $post = failedXPost($this->channel);
    $charge = xCreateChargeAt($this->now->subMinutes(70), $post);

    expect(reconcileNow())->toBe(['settled' => 0, 'refunded' => 1, 'charged' => 0])
        ->and($charge->fresh()->settled_at)->not->toBeNull()
        ->and($charge->refundedMicros())->toBe(15_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a create the pending marker holds waits for the operator', function (): void {
    $post = failedXPost($this->channel);
    $charge = xCreateChargeAt($this->now->subMinutes(70), $post, key: "x-post:{$post->id}:0:held");
    $post->update(['error_context' => [PublishCheckpoint::X_CREATE_PENDING => ['segment' => 0, 'hash' => 'held', 'key' => "x-post:{$post->id}:0:held"]]]);

    expect(reconcileNow())->toBe(['settled' => 0, 'refunded' => 0, 'charged' => 0])
        ->and($charge->fresh()->settled_at)->toBeNull()
        ->and($charge->refundedMicros())->toBe(0);
});

test('a create confirmed missing whose marker moved on is refunded once the segment went out on another charge', function (): void {
    $post = failedXPost($this->channel);
    $orphan = xCreateChargeAt($this->now->subMinutes(85), $post, key: "x-post:{$post->id}:0:before-edit");
    SettleWalletCharge::dispatchSync($orphan, ChargeOutcome::Unconfirmed);
    confirmCreateMissing($post, "x-post:{$post->id}:0:before-edit");
    $live = xCreateChargeAt($this->now->subMinutes(75), $post, key: "x-post:{$post->id}:0:after-edit");
    SettleWalletCharge::dispatchSync($live, ChargeOutcome::Succeeded, 0, '1900');
    $post->update(['error_context' => [ThreadProgress::KEY => [['hash' => 'after-edit', 'id' => '1900']]]]);

    reconcileNow();

    expect($orphan->fresh()->settled_at)->not->toBeNull()
        ->and($orphan->refundedMicros())->toBe(15_000)
        ->and($live->refundedMicros())->toBe(0)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('an earlier attempt whose refusal was never settled is refunded once the segment went out on another charge', function (): void {
    $post = failedXPost($this->channel, [ThreadProgress::KEY => [['hash' => 'second', 'id' => '1900']]]);
    $refused = xCreateChargeAt($this->now->subMinutes(85), $post, key: "x-post:{$post->id}:0:first");
    $live = xCreateChargeAt($this->now->subMinutes(75), $post, key: "x-post:{$post->id}:0:second");
    SettleWalletCharge::dispatchSync($live, ChargeOutcome::Succeeded, 0, '1900');

    reconcileNow();

    expect($refused->fresh()->refundedMicros())->toBe(15_000)
        ->and($live->fresh()->refundedMicros())->toBe(0)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('of two attempts written in the same second, the later one owns the live segment', function (): void {
    $post = failedXPost($this->channel, [ThreadProgress::KEY => [['hash' => 'second', 'id' => '1900']]]);
    [$earlier, $later] = collect(range(1, 2))->map(fn (): string => (string) Str::uuid7())->sort()->values()->all();
    $attempt = fn (string $id): WalletTransaction => WalletTransaction::factory()->create([
        'id' => $id,
        'wallet_id' => $this->wallet->id,
        'workspace_id' => $post->workspace_id,
        'chargeable_type' => $post->getMorphClass(),
        'chargeable_id' => $post->id,
        'segment' => 0,
        'idempotency_key' => "x-post:{$post->id}:0:{$id}",
        'created_at' => $this->now->subMinutes(75),
    ]);
    $attempt($later);
    $attempt($earlier);

    reconcileNow();

    expect(WalletTransaction::query()->findOrFail($later)->x_post_id)->toBe('1900')
        ->and(WalletTransaction::query()->findOrFail($later)->refundedMicros())->toBe(0)
        ->and(WalletTransaction::query()->findOrFail($earlier)->refundedMicros())->toBe(15_000);
});

test('refunds the run writes to earlier attempts never move the live segment off the latest one, whatever order they are settled in', function (): void {
    $post = failedXPost($this->channel, [ThreadProgress::KEY => [['hash' => 'third', 'id' => '1900']]]);
    [$latest, $middle, $earliest] = collect(range(1, 3))->map(fn (): string => (string) Str::uuid7())->sort()->values()->all();
    $attempt = fn (string $id, int $minutesAgo): WalletTransaction => WalletTransaction::factory()->create([
        'id' => $id,
        'wallet_id' => $this->wallet->id,
        'workspace_id' => $post->workspace_id,
        'chargeable_type' => $post->getMorphClass(),
        'chargeable_id' => $post->id,
        'segment' => 0,
        'idempotency_key' => "x-post:{$post->id}:0:{$id}",
        'created_at' => $this->now->subMinutes($minutesAgo),
    ]);
    $attempt($earliest, 85);
    $attempt($middle, 80);
    $attempt($latest, 75);

    expect(reconcileNow())->toBe(['settled' => 1, 'refunded' => 2, 'charged' => 0])
        ->and(WalletTransaction::query()->findOrFail($latest)->x_post_id)->toBe('1900')
        ->and(WalletTransaction::query()->findOrFail($latest)->refundedMicros())->toBe(0)
        ->and(WalletTransaction::query()->findOrFail($middle)->refundedMicros())->toBe(15_000)
        ->and(WalletTransaction::query()->findOrFail($earliest)->refundedMicros())->toBe(15_000);
});

test('a create confirmed missing on a failed post is refunded although the marker still holds it', function (): void {
    $post = failedXPost($this->channel);
    $charge = xCreateChargeAt($this->now->subMinutes(70), $post, key: "x-post:{$post->id}:0:sent");
    SettleWalletCharge::dispatchSync($charge, ChargeOutcome::Unconfirmed);
    keepConfirmedMissingMarker($post, "x-post:{$post->id}:0:sent");

    expect(reconcileNow())->toBe(['settled' => 0, 'refunded' => 1, 'charged' => 0])
        ->and($charge->refundedMicros())->toBe(15_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a create confirmed missing waits while its post is being published again', function (): void {
    $post = failedXPost($this->channel);
    $charge = xCreateChargeAt($this->now->subMinutes(70), $post, key: "x-post:{$post->id}:0:sent");
    SettleWalletCharge::dispatchSync($charge, ChargeOutcome::Unconfirmed);
    keepConfirmedMissingMarker($post, "x-post:{$post->id}:0:sent");
    $post->update(['status' => PostStatus::Publishing]);

    expect(reconcileNow())->toBe(['settled' => 0, 'refunded' => 0, 'charged' => 0])
        ->and($charge->fresh()->settled_at)->toBeNull();
});

test('a refund the reconcile decided for a create confirmed missing is dropped once a retry sent it again', function (): void {
    $post = failedXPost($this->channel);
    $key = "x-post:{$post->id}:0:sent";
    $charge = xCreateChargeAt($this->now->subMinutes(70), $post, key: $key);
    SettleWalletCharge::dispatchSync($charge, ChargeOutcome::Unconfirmed);
    keepConfirmedMissingMarker($post, $key);
    $settleWalletCharge = app(SettleWalletChargeAction::class);
    $this->mock(SettleWalletChargeAction::class)->shouldReceive('execute')->once()->andReturnUsing(function (mixed ...$arguments) use ($settleWalletCharge, $post, $key): bool {
        app(ChargeWallet::class)->execute($post->workspace->account, Operation::XPostCreate, 1, $post, $post->workspace, idempotencyKey: $key, reusesUnrefundedCharge: true, segment: 0);

        return $settleWalletCharge->execute(...$arguments);
    });

    reconcileNow();

    expect($charge->fresh()->settled_at)->toBeNull()
        ->and($charge->refundedMicros())->toBe(0)
        ->and($charge->fresh()->wasResent())->toBeTrue()
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a create without an answer stays paid after its post is deleted, since X may have billed it', function (): void {
    $post = failedXPost($this->channel);
    $charge = xCreateChargeAt($this->now->subMinutes(70), $post, key: "x-post:{$post->id}:0:sent");
    SettleWalletCharge::dispatchSync($charge, ChargeOutcome::Unconfirmed);
    $post->update(['error_context' => [PublishCheckpoint::X_CREATE_PENDING => ['segment' => 0, 'hash' => 'sent', 'key' => "x-post:{$post->id}:0:sent"]]]);
    $post->delete();

    expect(reconcileNow())->toBe(['settled' => 1, 'refunded' => 0, 'charged' => 0])
        ->and($charge->fresh()->settled_at)->not->toBeNull()
        ->and($charge->refundedMicros())->toBe(0);
});

test('a create whose settlement was lost stays paid after its post is deleted', function (): void {
    $post = failedXPost($this->channel);
    $charge = xCreateChargeAt($this->now->subMinutes(70), $post);
    $post->delete();

    reconcileNow();

    expect($charge->fresh()->settled_at)->not->toBeNull()
        ->and($charge->refundedMicros())->toBe(0);
});

test('a create confirmed missing whose marker moved on is refunded after its post is deleted', function (): void {
    $post = failedXPost($this->channel);
    $charge = xCreateChargeAt($this->now->subMinutes(70), $post, key: "x-post:{$post->id}:0:sent");
    SettleWalletCharge::dispatchSync($charge, ChargeOutcome::Unconfirmed);
    confirmCreateMissing($post, "x-post:{$post->id}:0:sent");
    $post->delete();

    reconcileNow();

    expect($charge->fresh()->refundedMicros())->toBe(15_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a create without an answer stays paid when its post lost the marker without a confirmation', function (): void {
    $post = failedXPost($this->channel);
    $charge = xCreateChargeAt($this->now->subMinutes(70), $post);
    SettleWalletCharge::dispatchSync($charge, ChargeOutcome::Unconfirmed);

    reconcileNow();

    expect($charge->fresh()->settled_at)->not->toBeNull()
        ->and($charge->refundedMicros())->toBe(0);
});

test('a create without an answer is stamped unconfirmed', function (): void {
    $charge = xCreateChargeAt($this->now->subMinutes(5), failedXPost($this->channel));

    SettleWalletCharge::dispatchSync($charge, ChargeOutcome::Unconfirmed);

    expect($charge->fresh()->wentUnanswered())->toBeTrue()
        ->and($charge->fresh()->settled_at)->toBeNull();
});

test('confirming on the retry that a create is missing on X stamps its charge', function (): void {
    $post = failedXPost($this->channel);
    $charge = xCreateChargeAt($this->now->subMinutes(5), $post, key: "x-post:{$post->id}:0:sent");
    $other = xCreateChargeAt($this->now->subMinutes(5), failedXPost($this->channel));
    $post->update(['error_context' => [PublishCheckpoint::X_CREATE_PENDING => ['segment' => 0, 'hash' => 'sent', 'key' => "x-post:{$post->id}:0:sent"]]]);

    expect(app(RetryFailedPost::class)->execute($post->fresh(), networkChecked: true))->toBe(RetryOutcome::Queued)
        ->and($charge->fresh()->wasConfirmedMissing())->toBeTrue()
        ->and($other->fresh()->wasConfirmedMissing())->toBeFalse();
});

test('a charge younger than the grace is left alone', function (): void {
    $post = failedXPost($this->channel);
    $charge = xCreateChargeAt($this->now->subMinutes(50), $post);

    expect(reconcileNow())->toBe(['settled' => 0, 'refunded' => 0, 'charged' => 0])
        ->and($charge->fresh()->settled_at)->toBeNull();
});

test('an unsettled read is refunded in full, since nothing confirmed what it returned', function (): void {
    $this->travelTo($this->now->subMinutes(70));
    $charge = app(ChargeWallet::class)->execute($this->channel->workspace->account, Operation::XPostRead, 10, $this->channel, $this->channel->workspace);
    $this->travelTo($this->now);

    expect(reconcileNow())->toBe(['settled' => 0, 'refunded' => 1, 'charged' => 0])
        ->and($charge->fresh()->settled_at)->not->toBeNull()
        ->and($charge->refundedMicros())->toBe(50_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('an unsettled alt text is kept and settled, since X got the request', function (): void {
    $post = failedXPost($this->channel);
    $charge = xCreateChargeAt($this->now->subMinutes(70), $post, operation: Operation::XMediaMetadataCreate);

    expect(reconcileNow())->toBe(['settled' => 1, 'refunded' => 0, 'charged' => 0])
        ->and($charge->fresh()->settled_at)->not->toBeNull()
        ->and($charge->refundedMicros())->toBe(0);
});

test('a live reply whose create charge was refunded is charged as an adjustment and may take the wallet below zero', function (): void {
    $account = SocialAccount::factory()->x()->create();
    $this->travelTo($this->now->subDays(2));
    $wallet = fundWalletThroughLedger($account->workspace->account->wallet, 15_000);
    $this->travelTo($this->now);
    $post = Post::factory()->forAccount($account)->published()->create([
        'content' => 'Plain text',
        'published_at' => $this->now->subHours(2),
        'meta' => ['thread_replies' => [['text' => 'Second', 'media' => []]]],
        'thread_reply_ids' => ['1901'],
    ]);
    $refunded = xCreateChargeAt($this->now->subHours(2), $post, 1);
    $this->travelTo($this->now->subHours(2));
    SettleWalletCharge::dispatchSync($refunded, ChargeOutcome::Failed);
    $paid = xCreateChargeAt($this->now->subHours(2), $post);
    SettleWalletCharge::dispatchSync($paid, ChargeOutcome::Succeeded, 0, $post->platform_post_id);

    $result = reconcileNow();

    $adjustment = WalletTransaction::query()->where('type', TransactionType::Adjustment)->whereMorphedTo('chargeable', $post)->sole();

    expect($result['charged'])->toBe(1)
        ->and($adjustment->amount_micros)->toBe(-15_000)
        ->and($adjustment->operation)->toBe(Operation::XPostCreate)
        ->and($adjustment->workspace_id)->toBe($post->workspace_id)
        ->and($adjustment->segment)->toBe(1)
        ->and($adjustment->meta)->toEqual(['reconciled' => true])
        ->and($wallet->fresh()->balance_micros)->toBe(-15_000)
        ->and(walletLedgerFailedChecks($wallet))->toBe([]);
});

test('a live segment with a link is charged at the price with a link', function (): void {
    $post = Post::factory()->forAccount($this->channel)->published()->create([
        'content' => 'Read https://example.com/post',
        'published_at' => $this->now->subHour(),
    ]);
    refundedXCreateChargeAt($this->now->subHours(2), $post);

    reconcileNow();

    expect(WalletTransaction::query()->where('type', TransactionType::Adjustment)->whereMorphedTo('chargeable', $post)->sole()->amount_micros)
        ->toBe(-Operation::XPostCreateWithLink->priceMicros())
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('two paid charges on one segment do not hide an unpaid one', function (): void {
    $post = Post::factory()->forAccount($this->channel)->published()->create([
        'content' => 'Plain text',
        'published_at' => $this->now->subHours(2),
        'meta' => ['thread_replies' => [['text' => 'Second', 'media' => []]]],
        'thread_reply_ids' => ['1901'],
    ]);
    refundedXCreateChargeAt($this->now->subHours(2), $post, 1);
    foreach (['first', 'second'] as $attempt) {
        $charge = xCreateChargeAt($this->now->subHours(2), $post, key: "x-post:{$post->id}:0:{$attempt}");
        SettleWalletCharge::dispatchSync($charge, ChargeOutcome::Succeeded, 0, "x-{$attempt}");
    }

    expect(reconcileNow()['charged'])->toBe(1)
        ->and(WalletTransaction::query()->where('type', TransactionType::Adjustment)->whereMorphedTo('chargeable', $post)->sole()->segment)
        ->toBe(1);
});

test('a live X segment whose only create charge was refunded is charged as an adjustment', function (): void {
    $post = Post::factory()->forAccount($this->channel)->published()->create([
        'content' => 'Plain text',
        'published_at' => $this->now->subHour(),
    ]);
    $refunded = xCreateChargeAt($this->now->subHours(2), $post);
    SettleWalletCharge::dispatchSync($refunded, ChargeOutcome::Failed);

    expect(reconcileNow()['charged'])->toBe(1);

    $adjustment = WalletTransaction::query()->where('type', TransactionType::Adjustment)->whereMorphedTo('chargeable', $post)->sole();

    expect($adjustment->segment)->toBe(0)
        ->and($adjustment->idempotency_key)->toBe("x-post-reconciled:{$post->id}:0")
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('back-charging locks no wallet when every live segment is paid', function (): void {
    $post = Post::factory()->forAccount($this->channel)->published()->create(['published_at' => $this->now->subHours(2)]);
    $paid = xCreateChargeAt($this->now->subHours(2), $post);
    SettleWalletCharge::dispatchSync($paid, ChargeOutcome::Succeeded, 0, $post->platform_post_id);
    $walletLocks = lockingSelectsOn('wallets');

    expect(reconcileNow()['charged'])->toBe(0)
        ->and($walletLocks)->toBeEmpty();
});

test('back-charging reads no post whose segments are all paid', function (): void {
    $single = Post::factory()->forAccount($this->channel)->published()->create(['published_at' => $this->now->subHours(2)]);
    $thread = Post::factory()->forAccount($this->channel)->published()->create([
        'published_at' => $this->now->subHours(2),
        'meta' => ['thread_replies' => [['text' => 'Second', 'media' => []]]],
        'thread_reply_ids' => ['1901'],
    ]);
    foreach ([[$single, 0], [$thread, 0], [$thread, 1]] as [$post, $segment]) {
        $charge = xCreateChargeAt($this->now->subHours(2), $post, $segment, key: "x-post:{$post->id}:{$segment}:paid");
        SettleWalletCharge::dispatchSync($charge, ChargeOutcome::Succeeded, 0, "x-{$post->id}-{$segment}");
    }
    $sanitizer = $this->spy(ContentSanitizer::class);

    expect(reconcileNow()['charged'])->toBe(0);
    $sanitizer->shouldNotHaveReceived('forPost');
});

test('X posts published before the first X charge are never charged', function (): void {
    Post::factory()->forAccount($this->channel)->published()->create(['published_at' => $this->now->subHours(3)]);
    $post = failedXPost($this->channel);
    xCreateChargeAt($this->now->subHours(2), $post);

    expect(reconcileNow()['charged'])->toBe(0)
        ->and(WalletTransaction::query()->where('type', TransactionType::Adjustment)->exists())->toBeFalse();
});

test('an X post published while wallet billing was off is never back-charged once it is on again', function (): void {
    xCreateChargeAt($this->now->subDays(3), failedXPost($this->channel));
    config()->set('trypost.wallet.enabled', false);
    $published = Post::factory()->forAccount($this->channel)->published()->create(['content' => 'Plain text', 'published_at' => $this->now->subDay()]);
    config()->set('trypost.wallet.enabled', true);

    expect(reconcileNow()['charged'])->toBe(0)
        ->and(WalletTransaction::query()->whereMorphedTo('chargeable', $published)->exists())->toBeFalse();
});

test('replies of a thread sent while wallet billing was off are never back-charged once it is on again', function (): void {
    $post = Post::factory()->forAccount($this->channel)->published()->create([
        'content' => 'Plain text',
        'published_at' => $this->now->subHours(2),
        'meta' => ['thread_replies' => [['text' => 'Second', 'media' => []], ['text' => 'Third', 'media' => []], ['text' => 'Fourth', 'media' => []]]],
        'thread_reply_ids' => ['1901', '1902', '1903'],
    ]);
    foreach ([0, 1] as $segment) {
        $charge = xCreateChargeAt($this->now->subHours(3), $post, $segment);
        SettleWalletCharge::dispatchSync($charge, ChargeOutcome::Succeeded, 0, "x-{$segment}");
    }

    expect(reconcileNow()['charged'])->toBe(0)
        ->and(WalletTransaction::query()->where('type', TransactionType::Adjustment)->whereMorphedTo('chargeable', $post)->exists())->toBeFalse();
});

test('only X posts TryPost published are back-charged', function (): void {
    xCreateChargeAt($this->now->subHours(2), failedXPost($this->channel));
    $imported = Post::factory()->forAccount($this->channel)->imported()->create(['published_at' => $this->now->subHour()]);
    $bluesky = Post::factory()->forAccount(SocialAccount::factory()->bluesky()->create(['workspace_id' => $this->channel->workspace_id]))->published()->create(['published_at' => $this->now->subHour()]);

    expect(reconcileNow()['charged'])->toBe(0)
        ->and(WalletTransaction::query()->where('type', TransactionType::Adjustment)->whereMorphedTo('chargeable', $imported)->exists())->toBeFalse()
        ->and(WalletTransaction::query()->where('type', TransactionType::Adjustment)->whereMorphedTo('chargeable', $bluesky)->exists())->toBeFalse();
});

test('a live X segment published over a week ago is never back-charged', function (): void {
    $old = Post::factory()->forAccount($this->channel)->published()->create(['platform_post_id' => '1800', 'published_at' => $this->now->subDays(8)]);
    refundedXCreateChargeAt($this->now->subDays(8), $old);
    $recent = Post::factory()->forAccount($this->channel)->published()->create(['platform_post_id' => '1900', 'published_at' => $this->now->subDays(2)]);
    refundedXCreateChargeAt($this->now->subDays(2), $recent);

    reconcileNow();

    expect(WalletTransaction::query()->where('idempotency_key', 'like', 'x-post-reconciled:%')->pluck('idempotency_key')->all())
        ->toBe(["x-post-reconciled:{$recent->id}:0"]);
});

test('reconciling again changes nothing', function (): void {
    $published = Post::factory()->forAccount($this->channel)->published()->create(['published_at' => $this->now->subHour()]);
    xCreateChargeAt($this->now->subHours(2), failedXPost($this->channel));
    xCreateChargeAt($this->now->subMinutes(70), $published);
    Post::factory()->forAccount($this->channel)->published()->create(['published_at' => $this->now->subMinutes(30)]);

    reconcileNow();
    $rows = WalletTransaction::query()->count();
    $balance = $this->wallet->fresh()->balance_micros;

    expect(reconcileNow())->toBe(['settled' => 0, 'refunded' => 0, 'charged' => 0])
        ->and(WalletTransaction::query()->count())->toBe($rows)
        ->and($this->wallet->fresh()->balance_micros)->toBe($balance);
});

test('with the wallet off the reconciliation never runs', function (): void {
    $event = scheduledEvent('wallets:reconcile');

    expect($event->filtersPass(app()))->toBeTrue();

    config()->set('trypost.wallet.enabled', false);

    expect($event->filtersPass(app()))->toBeFalse();
});

test('a ledger that adds up passes the check', function (): void {
    xCreateChargeAt($this->now->subMinutes(5), failedXPost($this->channel));
    Log::spy();

    app(VerifyWalletLedger::class)->execute($this->wallet->fresh());

    Log::shouldNotHaveReceived('error');
});

test('a balance changed outside the ledger fails the check and logs one error', function (): void {
    xCreateChargeAt($this->now->subMinutes(5), failedXPost($this->channel));
    DB::table('wallets')->where('id', $this->wallet->id)->update(['balance_micros' => 1]);
    Log::spy();

    app(VerifyWalletLedger::class)->execute($this->wallet->fresh());

    Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context): bool => $context === ['wallet_id' => $this->wallet->id, 'failed_checks' => ['balance_is_the_sum_of_the_ledger']]);
});

test('a row whose balance does not follow the one before fails the check', function (): void {
    xCreateChargeAt($this->now->subMinutes(5), failedXPost($this->channel));
    DB::table('wallet_transactions')->where('wallet_id', $this->wallet->id)->where('type', TransactionType::TopUp->value)->update(['balance_after_micros' => 5]);
    Log::spy();

    app(VerifyWalletLedger::class)->execute($this->wallet->fresh());

    Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context): bool => $context === ['wallet_id' => $this->wallet->id, 'failed_checks' => ['balance_after_follows_each_row']]);
});

test('rows written in the same second are followed in the order they were written', function (): void {
    $wallet = Wallet::factory()->withBalance(800_000)->create();
    [$topUp, $charge, $refund, $next] = collect(range(1, 4))->map(fn (): string => (string) Str::uuid7())->all();
    $row = fn (string $id, TransactionType $type, int $amountMicros, int $balanceAfterMicros, CarbonImmutable $at, ?string $refundedTransactionId = null): WalletTransaction => WalletTransaction::factory()->create([
        'id' => $id, 'wallet_id' => $wallet->id, 'type' => $type, 'amount_micros' => $amountMicros, 'balance_after_micros' => $balanceAfterMicros, 'refunded_transaction_id' => $refundedTransactionId, 'created_at' => $at,
    ]);

    $row($topUp, TransactionType::TopUp, 1_000_000, 1_000_000, $this->now->subMinute());
    $row($next, TransactionType::Charge, -200_000, 800_000, $this->now);
    $row($charge, TransactionType::Charge, -15_000, 985_000, $this->now);
    $row($refund, TransactionType::Refund, 15_000, 1_000_000, $this->now, $charge);

    expect(app(VerifyWalletLedger::class)->failedChecks($wallet))->toBe([]);
});

test('refunds above their charge fail the check', function (): void {
    $charge = xCreateChargeAt($this->now->subMinutes(5), failedXPost($this->channel));
    refundWalletCharge($charge, 30_000, ChargeOutcome::Failed);
    Log::spy();

    app(VerifyWalletLedger::class)->execute($this->wallet->fresh());

    Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context): bool => $context === ['wallet_id' => $this->wallet->id, 'failed_checks' => ['refunds_stay_within_their_charges']]);
});

test('the hourly reconcile settles what the queue missed and checks the wallets it touched', function (): void {
    $charge = xCreateChargeAt($this->now->subMinutes(70), failedXPost($this->channel));
    $untouched = Wallet::factory()->withBalance(5)->create();
    DB::table('wallets')->where('id', $this->wallet->id)->update(['balance_micros' => 1]);
    Log::spy();

    $this->artisan('wallets:reconcile')->assertSuccessful();

    expect($charge->fresh()->settled_at)->not->toBeNull();
    Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context): bool => $context === ['wallet_id' => $this->wallet->id, 'failed_checks' => ['balance_is_the_sum_of_the_ledger', 'balance_after_follows_each_row']]);
    Log::shouldNotHaveReceived('error', [Mockery::any(), Mockery::on(fn (array $context): bool => data_get($context, 'wallet_id') === $untouched->id)]);
});

test('the reconcile checks a wallet touched 90 minutes ago', function (): void {
    $this->travelTo($this->now->subMinutes(90));
    creditWallet($this->wallet, 1_000_000);
    DB::table('wallets')->where('id', $this->wallet->id)->update(['balance_micros' => 1]);
    $this->travelTo($this->now);
    Log::spy();

    $this->artisan('wallets:reconcile')->assertSuccessful();

    Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context): bool => data_get($context, 'wallet_id') === $this->wallet->id);
});

test('the reconcile leaves out a wallet last touched three hours ago', function (): void {
    $this->travelTo($this->now->subHours(3));
    creditWallet($this->wallet, 1_000_000);
    DB::table('wallets')->where('id', $this->wallet->id)->update(['balance_micros' => 1]);
    $this->travelTo($this->now);
    Log::spy();

    $this->artisan('wallets:reconcile')->assertSuccessful();

    Log::shouldNotHaveReceived('error');
});

test('a ledger that fails the check does not stop the check of the wallets after it', function (): void {
    $other = Wallet::factory()->create();
    creditWallet($this->wallet, 1_000_000);
    creditWallet($other, 1_000_000);
    DB::table('wallets')->whereIn('id', [$this->wallet->id, $other->id])->update(['balance_micros' => 1]);
    Log::spy();

    $this->artisan('wallets:reconcile')->assertSuccessful();

    Log::shouldHaveReceived('error')->twice();
});

test('a charge whose settlement throws is reported while the rest of the run still settles, back-charges and checks the ledgers', function (): void {
    Exceptions::fake();
    $broken = xCreateChargeAt($this->now->subMinutes(75), failedXPost($this->channel));
    $post = Post::factory()->forAccount($this->channel)->published()->create([
        'content' => 'Plain text',
        'platform_post_id' => '1900',
        'published_at' => $this->now->subMinutes(60),
        'meta' => ['thread_replies' => [['text' => 'Second', 'media' => []]]],
        'thread_reply_ids' => ['1901'],
    ]);
    $charge = xCreateChargeAt($this->now->subMinutes(70), $post);
    refundedXCreateChargeAt($this->now->subMinutes(70), $post, 1);
    $settleWalletCharge = app(SettleWalletChargeAction::class);
    $this->mock(SettleWalletChargeAction::class)->shouldReceive('execute')->andReturnUsing(function (WalletTransaction $settled, mixed ...$arguments) use ($settleWalletCharge, $broken): bool {
        throw_if($settled->is($broken), new RuntimeException('Deadlock found'));

        return $settleWalletCharge->execute($settled, ...$arguments);
    });
    DB::table('wallets')->where('id', $this->wallet->id)->update(['balance_micros' => 1]);
    Log::spy();

    $this->artisan('wallets:reconcile')
        ->expectsOutput('Settled 1, refunded 0, charged 1.')
        ->assertSuccessful();

    expect($broken->fresh()->settled_at)->toBeNull()
        ->and($charge->fresh()->settled_at)->not->toBeNull();
    Exceptions::assertReported(fn (RuntimeException $exception): bool => $exception->getMessage() === 'Deadlock found');
    Log::shouldHaveReceived('error')->once()->withArgs(fn (string $message, array $context): bool => $context === ['wallet_id' => $this->wallet->id, 'failed_checks' => ['balance_is_the_sum_of_the_ledger', 'balance_after_follows_each_row']]);
});

test('a charge settled meanwhile by the queue is not counted again', function (): void {
    $post = Post::factory()->forAccount($this->channel)->published()->create(['platform_post_id' => '1900']);
    $charge = xCreateChargeAt($this->now->subMinutes(70), $post);
    $settleWalletCharge = app(SettleWalletChargeAction::class);
    $this->mock(SettleWalletChargeAction::class)->shouldReceive('execute')->andReturnUsing(function (WalletTransaction $settled, mixed ...$arguments) use ($settleWalletCharge): bool {
        $settleWalletCharge->execute($settled, ChargeOutcome::Succeeded, 0, '1900');

        return $settleWalletCharge->execute($settled, ...$arguments);
    });

    expect(reconcileNow())->toBe(['settled' => 0, 'refunded' => 0, 'charged' => 0])
        ->and($charge->fresh()->settled_at)->not->toBeNull();
});

test('the reconcile runs every hour', function (): void {
    $event = scheduledEvent('wallets:reconcile');

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe(cronOf(fn (Event $event): Event => $event->hourly()));
});

test('reconciling every kind of unsettled charge and an unpaid segment, twice, leaves a ledger that adds up', function (): void {
    $this->travelTo($this->now->subMinutes(70));
    $read = app(ChargeWallet::class)->execute($this->channel->workspace->account, Operation::XPostRead, 10, $this->channel, $this->channel->workspace);
    $this->travelTo($this->now);
    $failed = failedXPost($this->channel);
    $altText = xCreateChargeAt($this->now->subMinutes(70), $failed, operation: Operation::XMediaMetadataCreate);
    $create = xCreateChargeAt($this->now->subMinutes(70), $failed);
    $unpaid = Post::factory()->forAccount($this->channel)->published()->create(['content' => 'Plain text', 'published_at' => $this->now->subMinutes(30)]);
    refundedXCreateChargeAt($this->now->subMinutes(30), $unpaid);

    expect(reconcileNow())->toBe(['settled' => 1, 'refunded' => 2, 'charged' => 1])
        ->and(reconcileNow())->toBe(['settled' => 0, 'refunded' => 0, 'charged' => 0])
        ->and($read->fresh()->refundedMicros())->toBe(50_000)
        ->and($altText->fresh()->refundedMicros())->toBe(0)
        ->and($create->fresh()->refundedMicros())->toBe(15_000)
        ->and(WalletTransaction::query()->where('type', TransactionType::Adjustment)->whereMorphedTo('chargeable', $unpaid)->sole()->amount_micros)->toBe(-15_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 5_000 - 15_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('inbox writes the queue never settled are settled as paid, never refunded', function (): void {
    $conversation = InboxConversation::factory()->create(['social_account_id' => $this->channel->id, 'kind' => ConversationKind::DirectMessage]);
    $message = InboxMessage::factory()->create(['inbox_conversation_id' => $conversation->id]);
    $account = $this->channel->workspace->account;
    $this->travelTo($this->now->subMinutes(70));
    $reply = app(ChargeWallet::class)->execute($account, Operation::XPostCreate, 1, $message, $this->channel->workspace, idempotencyKey: "x-inbox-reply:{$message->id}:hash");
    $directMessage = app(ChargeWallet::class)->execute($account, Operation::XDirectMessageCreate, 1, $conversation, $this->channel->workspace, idempotencyKey: "x-inbox-direct-message:{$conversation->id}:hash");

    expect(reconcileNow())->toBe(['settled' => 2, 'refunded' => 0, 'charged' => 0])
        ->and($reply->fresh()->settled_at)->not->toBeNull()
        ->and($reply->fresh()->x_post_id)->toBeNull()
        ->and($reply->fresh()->refundedMicros())->toBe(0)
        ->and($directMessage->fresh()->settled_at)->not->toBeNull()
        ->and($directMessage->fresh()->refundedMicros())->toBe(0)
        ->and(WalletTransaction::query()->where('type', TransactionType::Refund)->exists())->toBeFalse()
        ->and(WalletTransaction::query()->where('type', TransactionType::Adjustment)->exists())->toBeFalse()
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 15_000 - 15_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('inbox writes left unanswered stay paid and inbox reads left unsettled are refunded, with nothing back-charged', function (): void {
    $conversation = InboxConversation::factory()->create(['social_account_id' => $this->channel->id, 'kind' => ConversationKind::DirectMessage]);
    $message = InboxMessage::factory()->create(['inbox_conversation_id' => $conversation->id]);
    $account = $this->channel->workspace->account;
    $this->travelTo($this->now->subMinutes(70));
    $reply = app(ChargeWallet::class)->execute($account, Operation::XPostCreate, 1, $message, $this->channel->workspace, idempotencyKey: "x-inbox-reply:{$message->id}:hash");
    $directMessage = app(ChargeWallet::class)->execute($account, Operation::XDirectMessageCreate, 1, $conversation, $this->channel->workspace, idempotencyKey: "x-inbox-direct-message:{$conversation->id}:hash");
    $mentionsRead = app(ChargeWallet::class)->execute($account, Operation::XPostRead, 100, $this->channel, $this->channel->workspace);
    $eventsRead = app(ChargeWallet::class)->execute($account, Operation::XDirectMessageEventRead, 10, $this->channel, $this->channel->workspace);
    SettleWalletCharge::dispatchSync($reply, ChargeOutcome::Unconfirmed);
    SettleWalletCharge::dispatchSync($directMessage, ChargeOutcome::Unconfirmed);

    expect(reconcileNow())->toBe(['settled' => 2, 'refunded' => 2, 'charged' => 0])
        ->and($reply->fresh()->refundedMicros())->toBe(0)
        ->and($directMessage->fresh()->refundedMicros())->toBe(0)
        ->and($mentionsRead->fresh()->refundedMicros())->toBe(500_000)
        ->and($eventsRead->fresh()->refundedMicros())->toBe(100_000)
        ->and(WalletTransaction::query()->where('type', TransactionType::Adjustment)->exists())->toBeFalse()
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 15_000 - 15_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});
