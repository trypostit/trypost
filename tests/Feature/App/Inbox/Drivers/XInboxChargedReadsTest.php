<?php

declare(strict_types=1);

use App\Actions\Wallet\SettleWalletCharge;
use App\Enums\Wallet\ChargeOutcome;
use App\Enums\Wallet\Operation;
use App\Enums\Wallet\XBilledResourceType;
use App\Exceptions\Inbox\XInboxReadSkippedException;
use App\Jobs\Wallet\CheckWalletBalance;
use App\Jobs\Wallet\SettleWalletCharge as SettleWalletChargeJob;
use App\Models\SocialAccount;
use App\Models\WalletTransaction;
use App\Services\Inbox\Drivers\Concerns\ChargesXInboxReads;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function (): void {
    config()->set(['trypost.self_hosted' => false, 'trypost.wallet.enabled' => true]);
    Queue::fake([CheckWalletBalance::class]);

    $this->channel = SocialAccount::factory()->x()->create(['x_inbox_enabled_at' => now()->subDay()]);
    subscribeAccount($this->channel->workspace->account);
    $this->wallet = fundWalletThroughLedger($this->channel->workspace->account->wallet, 10_000_000);
    $this->mentionsUrl = config('trypost.platforms.x.api').'/users/1/mentions';
});

function xInboxReader(): object
{
    return new class
    {
        use ChargesXInboxReads;

        public function read(SocialAccount $account, Operation $operation, XBilledResourceType $type, int $quantity, string $url): Response
        {
            return $this->chargedInboxRead($account, $operation, $type, $quantity, fn (): Response => Http::get($url)->throw());
        }
    };
}

/**
 * @return list<string>
 */
function xPaidResourceIds(): array
{
    return walletCharges()->flatMap(fn (WalletTransaction $charge): array => data_get($charge->meta, 'x_resources.ids', []))->sort()->values()->all();
}

function xInboxPosts(int $count, int $offset = 0): array
{
    return ['data' => collect(range(1, $count))->map(fn (int $index): array => ['id' => (string) (1_900_000 + $offset + $index)])->all()];
}

test('a charged inbox read keeps only the charge for the resources X returned', function (): void {
    Http::fake([$this->mentionsUrl => Http::response(xInboxPosts(3))]);

    xInboxReader()->read($this->channel, Operation::XPostRead, XBilledResourceType::Post, 100, $this->mentionsUrl);

    $charge = walletCharges()->sole();
    expect($charge->operation)->toBe(Operation::XPostRead)
        ->and($charge->quantity)->toBe(100)
        ->and($charge->amount_micros)->toBe(-500_000)
        ->and($charge->fresh()->settled_at)->not->toBeNull()
        ->and(walletRefundedMicros())->toBe(97 * 5_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 3 * 5_000)
        ->and(xPaidResourceIds())->toBe(['1900001', '1900002', '1900003'])
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a read that returns every resource held is not refunded', function (): void {
    Http::fake([$this->mentionsUrl => Http::response(xInboxPosts(2))]);

    xInboxReader()->read($this->channel, Operation::XDirectMessageEventRead, XBilledResourceType::DirectMessageEvent, 2, $this->mentionsUrl);

    $charge = walletCharges()->sole();
    expect($charge->operation)->toBe(Operation::XDirectMessageEventRead)
        ->and($charge->amount_micros)->toBe(-20_000)
        ->and($charge->fresh()->settled_at)->not->toBeNull()
        ->and(walletRefundedMicros())->toBe(0)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 20_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('an empty read costs nothing', function (): void {
    Http::fake([$this->mentionsUrl => Http::response(['meta' => ['result_count' => 0]])]);

    xInboxReader()->read($this->channel, Operation::XPostRead, XBilledResourceType::Post, 100, $this->mentionsUrl);

    expect(walletCharges()->sole()->fresh()->settled_at)->not->toBeNull()
        ->and(walletRefundedMicros())->toBe(500_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('the same resources read twice the same day are charged once', function (): void {
    Http::fakeSequence($this->mentionsUrl)
        ->push(xInboxPosts(3))
        ->push(xInboxPosts(4));

    xInboxReader()->read($this->channel, Operation::XPostRead, XBilledResourceType::Post, 100, $this->mentionsUrl);
    xInboxReader()->read($this->channel, Operation::XPostRead, XBilledResourceType::Post, 100, $this->mentionsUrl);

    expect(walletCharges())->toHaveCount(2)
        ->and(walletCharges()->every(fn (WalletTransaction $charge): bool => filled($charge->fresh()->settled_at)))->toBeTrue()
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 4 * 5_000)
        ->and(walletRefundedMicros())->toBe(97 * 5_000 + 99 * 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('the same resources read again the next day are charged again', function (): void {
    Http::fake([$this->mentionsUrl => Http::response(xInboxPosts(2))]);

    xInboxReader()->read($this->channel, Operation::XPostRead, XBilledResourceType::Post, 100, $this->mentionsUrl);
    $this->travelTo(now('UTC')->addDay());
    xInboxReader()->read($this->channel, Operation::XPostRead, XBilledResourceType::Post, 100, $this->mentionsUrl);

    expect($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 4 * 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a resource paid for as a post is still charged as a direct message event', function (): void {
    Http::fake([$this->mentionsUrl => Http::response(xInboxPosts(1))]);

    xInboxReader()->read($this->channel, Operation::XPostRead, XBilledResourceType::Post, 1, $this->mentionsUrl);
    xInboxReader()->read($this->channel, Operation::XDirectMessageEventRead, XBilledResourceType::DirectMessageEvent, 1, $this->mentionsUrl);

    expect($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 5_000 - 10_000)
        ->and(walletRefundedMicros())->toBe(0)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a read that throws is refunded in full and rethrown', function (): void {
    Http::fake([$this->mentionsUrl => Http::failedConnection()]);

    expect(fn () => xInboxReader()->read($this->channel, Operation::XPostRead, XBilledResourceType::Post, 100, $this->mentionsUrl))
        ->toThrow(ConnectionException::class);

    expect(walletCharges()->sole()->fresh()->settled_at)->not->toBeNull()
        ->and(walletRefundedMicros())->toBe(500_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000)
        ->and(xPaidResourceIds())->toBe([])
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a read that throws keeps its own exception when the refund fails too, and leaves the charge unsettled', function (): void {
    Http::fake([$this->mentionsUrl => Http::failedConnection()]);
    $this->mock(SettleWalletCharge::class)
        ->shouldReceive('execute')
        ->with(Mockery::any(), ChargeOutcome::Failed)
        ->andThrow(new RuntimeException('Refund failed.'));

    expect(fn () => xInboxReader()->read($this->channel, Operation::XPostRead, XBilledResourceType::Post, 100, $this->mentionsUrl))
        ->toThrow(ConnectionException::class);

    expect(walletCharges()->sole()->fresh()->settled_at)->toBeNull()
        ->and(walletRefundedMicros())->toBe(0)
        ->and(xPaidResourceIds())->toBe([])
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 500_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('with the switch off nothing is sent or charged', function (): void {
    Http::fake();
    $this->channel->forceFill(['x_inbox_enabled_at' => null])->save();

    expect(fn () => xInboxReader()->read($this->channel, Operation::XPostRead, XBilledResourceType::Post, 100, $this->mentionsUrl))
        ->toThrow(XInboxReadSkippedException::class);

    Http::assertNothingSent();
    expect(walletCharges())->toBeEmpty()
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('without balance nothing is sent and the read is skipped', function (): void {
    Http::fake();
    setWalletBalanceThroughLedger($this->wallet, 4_000);

    expect(fn () => xInboxReader()->read($this->channel, Operation::XPostRead, XBilledResourceType::Post, 1, $this->mentionsUrl))
        ->toThrow(XInboxReadSkippedException::class);

    Http::assertNothingSent();
    expect(walletCharges())->toBeEmpty()
        ->and($this->wallet->fresh()->balance_micros)->toBe(4_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('with the wallet off the read is sent and nothing is charged', function (): void {
    config()->set('trypost.wallet.enabled', false);
    $this->channel->forceFill(['x_inbox_enabled_at' => null])->save();
    Http::fake([$this->mentionsUrl => Http::response(xInboxPosts(3))]);

    $response = xInboxReader()->read($this->channel, Operation::XPostRead, XBilledResourceType::Post, 100, $this->mentionsUrl);

    Http::assertSentCount(1);
    expect($response->json('data'))->toHaveCount(3)
        ->and(walletCharges())->toBeEmpty()
        ->and(xPaidResourceIds())->toBe([])
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a read that returns more resources than it held claims only the ones it pays for', function (): void {
    Http::fake([$this->mentionsUrl => Http::response(xInboxPosts(5))]);

    xInboxReader()->read($this->channel, Operation::XPostRead, XBilledResourceType::Post, 3, $this->mentionsUrl);

    expect(xPaidResourceIds())->toBe(['1900001', '1900002', '1900003'])
        ->and(walletCharges()->sole()->fresh()->settled_at)->not->toBeNull()
        ->and(walletRefundedMicros())->toBe(0)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 3 * 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a settlement that fails leaves no resource claimed, keeps the answer and queues the settlement on what X returned', function (): void {
    Queue::fake([SettleWalletChargeJob::class]);
    Http::fake([$this->mentionsUrl => Http::response(xInboxPosts(3))]);
    $this->mock(SettleWalletCharge::class)
        ->shouldReceive('execute')
        ->with(Mockery::any(), ChargeOutcome::Partial, 3, null, false, ['type' => 'post', 'ids' => ['1900001', '1900002', '1900003']])
        ->andThrow(new RuntimeException('Settlement failed.'));

    $response = xInboxReader()->read($this->channel, Operation::XPostRead, XBilledResourceType::Post, 100, $this->mentionsUrl);

    Queue::assertPushed(SettleWalletChargeJob::class, fn (SettleWalletChargeJob $job): bool => $job->outcome === ChargeOutcome::Partial && $job->returnedQuantity === 3);
    expect($response->json('data'))->toHaveCount(3)
        ->and(xPaidResourceIds())->toBe([])
        ->and(walletCharges()->sole()->fresh()->settled_at)->toBeNull()
        ->and(walletRefundedMicros())->toBe(0)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 500_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a read sent just before midnight and settled after it is paid on the day it was sent', function (): void {
    $sentAt = now('UTC')->addDay()->startOfDay()->subSecond();
    $this->travelTo($sentAt);
    Http::fake([$this->mentionsUrl => function () use ($sentAt) {
        $this->travelTo($sentAt->addSeconds(2));

        return Http::response(xInboxPosts(1));
    }]);

    xInboxReader()->read($this->channel, Operation::XPostRead, XBilledResourceType::Post, 1, $this->mentionsUrl);
    xInboxReader()->read($this->channel, Operation::XPostRead, XBilledResourceType::Post, 1, $this->mentionsUrl);

    expect(xPaidResourceIds())->toBe(['1900001', '1900001'])
        ->and(walletRefundedMicros())->toBe(0)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 2 * 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});
