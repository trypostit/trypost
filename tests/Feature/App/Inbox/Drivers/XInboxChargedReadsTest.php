<?php

declare(strict_types=1);

use App\Actions\Wallet\SettleWalletCharge;
use App\Enums\Wallet\ChargeOutcome;
use App\Enums\Wallet\Operation;
use App\Enums\Wallet\TransactionType;
use App\Exceptions\Inbox\XInboxReadSkipped;
use App\Jobs\Wallet\CheckWalletBalance;
use App\Models\SocialAccount;
use App\Models\WalletTransaction;
use App\Models\XBilledResource;
use App\Services\Inbox\Drivers\Concerns\ChargesXInboxReads;
use App\Support\Wallet\XBilledResources;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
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

        public function read(SocialAccount $account, Operation $operation, string $resourceType, int $quantity, string $url): Response
        {
            return $this->chargedInboxRead(
                $account,
                $operation,
                $resourceType,
                $quantity,
                fn (): Response => Http::get($url)->throw(),
                fn (Response $response): array => collect($response->json('data', []))->pluck('id')->all(),
            );
        }
    };
}

function xInboxPosts(int $count, int $offset = 0): array
{
    return ['data' => collect(range(1, $count))->map(fn (int $index): array => ['id' => (string) (1_900_000 + $offset + $index)])->all()];
}

function xInboxCharges(): Collection
{
    return WalletTransaction::query()->where('type', TransactionType::Charge)->orderBy('id')->get();
}

function xInboxRefundedMicros(): int
{
    return (int) WalletTransaction::query()->where('type', TransactionType::Refund)->sum('amount_micros');
}

test('charges only the resources x returned', function (): void {
    Http::fake([$this->mentionsUrl => Http::response(xInboxPosts(3))]);

    xInboxReader()->read($this->channel, Operation::XPostRead, XBilledResources::POST, 100, $this->mentionsUrl);

    $charge = xInboxCharges()->sole();
    expect($charge->operation)->toBe(Operation::XPostRead)
        ->and($charge->quantity)->toBe(100)
        ->and($charge->amount_micros)->toBe(-500_000)
        ->and($charge->fresh()->settled_at)->not->toBeNull()
        ->and(xInboxRefundedMicros())->toBe(97 * 5_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 3 * 5_000)
        ->and(XBilledResource::query()->where('wallet_id', $this->wallet->id)->count())->toBe(3)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a read that returns every resource held is not refunded', function (): void {
    Http::fake([$this->mentionsUrl => Http::response(xInboxPosts(2))]);

    xInboxReader()->read($this->channel, Operation::XDmEventRead, XBilledResources::DM_EVENT, 2, $this->mentionsUrl);

    $charge = xInboxCharges()->sole();
    expect($charge->operation)->toBe(Operation::XDmEventRead)
        ->and($charge->amount_micros)->toBe(-20_000)
        ->and($charge->fresh()->settled_at)->not->toBeNull()
        ->and(xInboxRefundedMicros())->toBe(0)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 20_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('an empty read costs nothing', function (): void {
    Http::fake([$this->mentionsUrl => Http::response(['meta' => ['result_count' => 0]])]);

    xInboxReader()->read($this->channel, Operation::XPostRead, XBilledResources::POST, 100, $this->mentionsUrl);

    expect(xInboxCharges()->sole()->fresh()->settled_at)->not->toBeNull()
        ->and(xInboxRefundedMicros())->toBe(500_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('the same resources read twice the same day are charged once', function (): void {
    Http::fakeSequence($this->mentionsUrl)
        ->push(xInboxPosts(3))
        ->push(xInboxPosts(4));

    xInboxReader()->read($this->channel, Operation::XPostRead, XBilledResources::POST, 100, $this->mentionsUrl);
    xInboxReader()->read($this->channel, Operation::XPostRead, XBilledResources::POST, 100, $this->mentionsUrl);

    expect(xInboxCharges())->toHaveCount(2)
        ->and(xInboxCharges()->every(fn (WalletTransaction $charge): bool => filled($charge->fresh()->settled_at)))->toBeTrue()
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 4 * 5_000)
        ->and(xInboxRefundedMicros())->toBe(97 * 5_000 + 99 * 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('the same resources read again the next day are charged again', function (): void {
    Http::fake([$this->mentionsUrl => Http::response(xInboxPosts(2))]);

    xInboxReader()->read($this->channel, Operation::XPostRead, XBilledResources::POST, 100, $this->mentionsUrl);
    $this->travelTo(now('UTC')->addDay());
    xInboxReader()->read($this->channel, Operation::XPostRead, XBilledResources::POST, 100, $this->mentionsUrl);

    expect($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 4 * 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a resource paid for as a post is still charged as a direct message event', function (): void {
    Http::fake([$this->mentionsUrl => Http::response(xInboxPosts(1))]);

    xInboxReader()->read($this->channel, Operation::XPostRead, XBilledResources::POST, 1, $this->mentionsUrl);
    xInboxReader()->read($this->channel, Operation::XDmEventRead, XBilledResources::DM_EVENT, 1, $this->mentionsUrl);

    expect($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 5_000 - 10_000)
        ->and(xInboxRefundedMicros())->toBe(0)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a read that throws is refunded in full and rethrown', function (): void {
    Http::fake([$this->mentionsUrl => Http::failedConnection()]);

    expect(fn () => xInboxReader()->read($this->channel, Operation::XPostRead, XBilledResources::POST, 100, $this->mentionsUrl))
        ->toThrow(ConnectionException::class);

    expect(xInboxCharges()->sole()->fresh()->settled_at)->not->toBeNull()
        ->and(xInboxRefundedMicros())->toBe(500_000)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000)
        ->and(XBilledResource::query()->count())->toBe(0)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('with the switch off nothing is sent or charged', function (): void {
    Http::fake();
    $this->channel->forceFill(['x_inbox_enabled_at' => null])->save();

    expect(fn () => xInboxReader()->read($this->channel, Operation::XPostRead, XBilledResources::POST, 100, $this->mentionsUrl))
        ->toThrow(XInboxReadSkipped::class);

    Http::assertNothingSent();
    expect(xInboxCharges())->toBeEmpty()
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('without balance nothing is sent and the read is skipped', function (): void {
    Http::fake();
    setWalletBalanceThroughLedger($this->wallet, 4_000);

    expect(fn () => xInboxReader()->read($this->channel, Operation::XPostRead, XBilledResources::POST, 1, $this->mentionsUrl))
        ->toThrow(XInboxReadSkipped::class);

    Http::assertNothingSent();
    expect(xInboxCharges())->toBeEmpty()
        ->and($this->wallet->fresh()->balance_micros)->toBe(4_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('with the wallet off the read is sent and nothing is charged', function (): void {
    config()->set('trypost.wallet.enabled', false);
    $this->channel->forceFill(['x_inbox_enabled_at' => null])->save();
    Http::fake([$this->mentionsUrl => Http::response(xInboxPosts(3))]);

    $response = xInboxReader()->read($this->channel, Operation::XPostRead, XBilledResources::POST, 100, $this->mentionsUrl);

    Http::assertSentCount(1);
    expect($response->json('data'))->toHaveCount(3)
        ->and(xInboxCharges())->toBeEmpty()
        ->and(XBilledResource::query()->count())->toBe(0)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a read that returns more resources than it held claims only the ones it pays for', function (): void {
    Http::fake([$this->mentionsUrl => Http::response(xInboxPosts(5))]);

    xInboxReader()->read($this->channel, Operation::XPostRead, XBilledResources::POST, 3, $this->mentionsUrl);

    expect(XBilledResource::query()->orderBy('resource_id')->pluck('resource_id')->all())->toBe(['1900001', '1900002', '1900003'])
        ->and(xInboxCharges()->sole()->fresh()->settled_at)->not->toBeNull()
        ->and(xInboxRefundedMicros())->toBe(0)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 3 * 5_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a settlement that fails leaves no resource claimed and the charge unsettled', function (): void {
    Http::fake([$this->mentionsUrl => Http::response(xInboxPosts(3))]);
    $this->mock(SettleWalletCharge::class)
        ->shouldReceive('execute')
        ->with(Mockery::any(), ChargeOutcome::Partial, 3)
        ->andThrow(new RuntimeException('Settlement failed.'));

    expect(fn () => xInboxReader()->read($this->channel, Operation::XPostRead, XBilledResources::POST, 100, $this->mentionsUrl))
        ->toThrow(RuntimeException::class, 'Settlement failed.');

    expect(XBilledResource::query()->count())->toBe(0)
        ->and(xInboxCharges()->sole()->fresh()->settled_at)->toBeNull()
        ->and(xInboxRefundedMicros())->toBe(0)
        ->and($this->wallet->fresh()->balance_micros)->toBe(10_000_000 - 500_000)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});
