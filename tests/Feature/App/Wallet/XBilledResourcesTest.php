<?php

declare(strict_types=1);

use App\Actions\Wallet\ChargeWallet;
use App\Actions\Wallet\ChargeXRead;
use App\Actions\Wallet\SettleWalletCharge;
use App\Dto\Wallet\XReadSettlement;
use App\Enums\Wallet\ChargeOutcome;
use App\Enums\Wallet\Operation;
use App\Enums\Wallet\XBilledResourceType;
use App\Jobs\Wallet\CheckWalletBalance;
use App\Models\SocialAccount;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\Wallet\WalletLock;
use App\Support\Wallet\XBilledResources;
use Illuminate\Cache\ArrayStore;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

beforeEach(function (): void {
    config()->set(['trypost.self_hosted' => false, 'trypost.wallet.enabled' => true]);
    Queue::fake([CheckWalletBalance::class]);
    $this->channel = SocialAccount::factory()->x()->create();
    $this->wallet = fundWalletThroughLedger($this->channel->workspace->account->wallet, 1_000_000);
});

/**
 * @param  list<string>  $ids
 */
function readXPosts(SocialAccount $channel, array $ids, XBilledResourceType $type = XBilledResourceType::Post): WalletTransaction
{
    $url = 'https://api.x.test/tweets/'.Str::uuid();
    Http::fake([$url => Http::response(['data' => collect($ids)->map(fn (string $id): array => ['id' => $id])->all()])]);

    app(ChargeXRead::class)->send(
        $channel,
        3,
        $channel,
        fn (): Response => Http::get($url),
        XReadSettlement::onResources($type),
    );

    return walletCharges()->last()->fresh();
}

/**
 * @param  list<string>  $ids
 * @return list<string>
 */
function unpaidXPosts(Wallet $wallet, array $ids, XBilledResourceType $type = XBilledResourceType::Post): array
{
    return WalletLock::run($wallet->id, fn (Wallet $locked): array => XBilledResources::paidOn($locked, $type, now())->unpaid($ids));
}

test('the ids a read paid for are written on its charge', function (): void {
    $charge = readXPosts($this->channel, ['1', '2', '2']);

    expect($charge->meta)->toEqual(['x_resources' => ['type' => 'post', 'ids' => ['1', '2'], 'day' => now('UTC')->toDateString()]])
        ->and($charge->settled_at)->not->toBeNull()
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000 - 2 * Operation::XPostRead->priceMicros())
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('settling a charge adds its x resources to the meta it already had', function (): void {
    $charge = app(ChargeWallet::class)->execute($this->wallet->account, Operation::XPostRead, 1, $this->channel, $this->channel->workspace, ['source' => 'test']);

    app(SettleWalletCharge::class)->execute($charge, ChargeOutcome::Succeeded, paidXResources: ['type' => 'post', 'ids' => ['1']]);

    expect($charge->fresh()->meta)->toEqual(['source' => 'test', 'x_resources' => ['type' => 'post', 'ids' => ['1']]])
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000 - Operation::XPostRead->priceMicros())
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a re-read the same UTC day pays only for the ids not paid yet', function (): void {
    readXPosts($this->channel, ['1', '2']);
    $charge = readXPosts($this->channel, ['2', '3']);

    expect(data_get($charge->meta, 'x_resources.ids'))->toBe(['3'])
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000 - 3 * Operation::XPostRead->priceMicros())
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a lost cache is rebuilt from the charges and never charges twice', function (): void {
    readXPosts($this->channel, ['1', '2']);
    Cache::flush();
    $charge = readXPosts($this->channel, ['1', '2']);

    expect(data_get($charge->meta, 'x_resources.ids'))->toBe([])
        ->and(walletRefunds()->last()->amount_micros)->toBe(3 * Operation::XPostRead->priceMicros())
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000 - 2 * Operation::XPostRead->priceMicros())
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a cache written before a later charge still counts that charge', function (): void {
    readXPosts($this->channel, ['1']);
    $staleCache = Cache::get("wallet:{$this->wallet->id}:x-paid:post:".now('UTC')->toDateString());
    readXPosts($this->channel, ['2']);
    Cache::put("wallet:{$this->wallet->id}:x-paid:post:".now('UTC')->toDateString(), $staleCache, now('UTC')->endOfDay());

    $charge = readXPosts($this->channel, ['1', '2']);

    expect($staleCache['ids'])->toBe(['1'])
        ->and(data_get($charge->meta, 'x_resources.ids'))->toBe([])
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000 - 2 * Operation::XPostRead->priceMicros())
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a read on the next UTC day is charged again', function (): void {
    readXPosts($this->channel, ['1']);
    $this->travelTo(now('UTC')->addDay()->startOfDay()->addMinute());
    $charge = readXPosts($this->channel, ['1']);

    expect(data_get($charge->meta, 'x_resources.ids'))->toBe(['1'])
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000 - 2 * Operation::XPostRead->priceMicros())
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a read on the next UTC day is charged again after the cache is lost', function (): void {
    readXPosts($this->channel, ['1']);
    $this->travelTo(now('UTC')->addDay()->startOfDay()->addMinute());
    Cache::flush();

    expect(unpaidXPosts($this->wallet, ['1']))->toBe(['1']);
});

test('keeps resource types apart', function (): void {
    readXPosts($this->channel, ['1']);
    Cache::flush();

    expect(unpaidXPosts($this->wallet, ['1'], XBilledResourceType::DirectMessageEvent))->toBe(['1'])
        ->and(unpaidXPosts($this->wallet, ['1']))->toBe([]);
});

test('keeps wallets apart', function (): void {
    readXPosts($this->channel, ['1']);
    $other = SocialAccount::factory()->x()->create()->workspace->account->wallet;

    expect(unpaidXPosts($other, ['1']))->toBe(['1']);
});

test('refuses to read outside a transaction', function (): void {
    DB::shouldReceive('transactionLevel')->once()->andReturn(0);

    XBilledResources::paidOn($this->wallet, XBilledResourceType::Post, now());
})->throws(LogicException::class);

test('settling a charge refuses any other change to its meta', function (): void {
    $charge = app(ChargeWallet::class)->execute($this->wallet->account, Operation::XPostRead, 1, $this->channel, $this->channel->workspace, ['source' => 'test']);

    expect(fn () => $charge->update(['settled_at' => now(), 'meta' => ['source' => 'other', 'x_resources' => ['type' => 'post', 'ids' => ['1']]]]))
        ->toThrow(LogicException::class)
        ->and(fn () => $charge->fresh()->update(['meta' => ['source' => 'test', 'x_resources' => ['type' => 'post', 'ids' => ['1']]]]))
        ->toThrow(LogicException::class);
});

test('a failing cache counts as empty and is never written, so a re-read the same UTC day is still refunded', function (): void {
    Cache::extend('failing', fn () => Cache::repository(new class extends ArrayStore
    {
        public function get($key): mixed
        {
            throw new RuntimeException('The cache is down.');
        }

        public function put($key, $value, $seconds): bool
        {
            throw new RuntimeException('The cache is down.');
        }
    }));
    config()->set(['cache.stores.failing' => ['driver' => 'failing'], 'cache.default' => 'failing']);

    readXPosts($this->channel, ['1', '2']);
    $charge = readXPosts($this->channel, ['1', '2', '3']);

    expect(data_get($charge->meta, 'x_resources.ids'))->toBe(['3'])
        ->and(walletRefunds()->last()->amount_micros)->toBe(2 * Operation::XPostRead->priceMicros())
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000 - 3 * Operation::XPostRead->priceMicros())
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
});

test('a charge held just before midnight for a read sent after it records the ids under the new day', function (): void {
    $this->travelTo(now('UTC')->addDay()->startOfDay()->subSecond());
    $charge = app(ChargeWallet::class)->execute($this->wallet->account, Operation::XPostRead, 3, $this->channel, $this->channel->workspace);
    $this->travelTo(now('UTC')->addSeconds(2));

    WalletLock::run($this->wallet->id, function (Wallet $wallet) use ($charge): void {
        $billed = XBilledResources::paidOn($wallet, XBilledResourceType::Post, now());
        app(SettleWalletCharge::class)->execute($charge, ChargeOutcome::Partial, 1, paidXResources: $billed->record(['1']));
    });
    Cache::flush();

    expect(data_get($charge->fresh()->meta, 'x_resources.day'))->toBe(now('UTC')->toDateString())
        ->and(unpaidXPosts($this->wallet, ['1']))->toBe([])
        ->and($this->wallet->fresh()->balance_micros)->toBe(1_000_000 - Operation::XPostRead->priceMicros())
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);

    $this->travelTo(now('UTC')->subDay());

    expect(unpaidXPosts($this->wallet, ['1']))->toBe(['1']);
});

test('a charge settled up to a minute before the cache was written still counts, one settled earlier is left to the cache', function (int $secondsBefore, array $unpaid): void {
    $checkedAt = now('UTC')->addDay()->startOfDay()->addHours(12);
    $this->travelTo($checkedAt->subSeconds($secondsBefore));
    $charge = app(ChargeWallet::class)->execute($this->wallet->account, Operation::XPostRead, 1, $this->channel, $this->channel->workspace);
    app(SettleWalletCharge::class)->execute($charge, ChargeOutcome::Succeeded, paidXResources: ['type' => 'post', 'ids' => ['9'], 'day' => $checkedAt->toDateString()]);
    $this->travelTo($checkedAt);
    Cache::put("wallet:{$this->wallet->id}:x-paid:post:{$checkedAt->toDateString()}", ['ids' => [], 'checked_at' => $checkedAt->getTimestamp()], $checkedAt->endOfDay());

    expect(unpaidXPosts($this->wallet, ['9']))->toBe($unpaid)
        ->and(walletLedgerFailedChecks($this->wallet))->toBe([]);
})->with([
    'thirty seconds before' => [30, []],
    'ninety seconds before' => [90, ['9']],
]);
