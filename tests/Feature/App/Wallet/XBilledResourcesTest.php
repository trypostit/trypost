<?php

declare(strict_types=1);

use App\Console\Commands\Wallet\PruneXBilledResources;
use App\Enums\Wallet\XBilledResourceType;
use App\Models\Account;
use App\Models\Wallet;
use App\Models\XBilledResource;
use App\Support\Wallet\WalletLock;
use App\Support\Wallet\XBilledResources;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

function claimXResources(Wallet $wallet, array $ids, XBilledResourceType $type = XBilledResourceType::Post): array
{
    return WalletLock::run($wallet->id, fn (Wallet $locked): array => XBilledResources::claimUnbilled($locked, $type, $ids, now()));
}

beforeEach(function () {
    $this->wallet = Account::factory()->create()->wallet;
});

test('claims only the ids not billed today', function () {
    expect(claimXResources($this->wallet, ['1', '2']))->toBe(['1', '2'])
        ->and(claimXResources($this->wallet, ['2', '3']))->toBe(['3'])
        ->and(claimXResources($this->wallet, ['3', '3', '4']))->toBe(['4'])
        ->and(claimXResources($this->wallet, []))->toBe([])
        ->and(XBilledResource::query()->count())->toBe(4);
});

test('keeps resource types apart', function () {
    claimXResources($this->wallet, ['1']);

    expect(claimXResources($this->wallet, ['1'], XBilledResourceType::DirectMessageEvent))->toBe(['1']);
});

test('bills again on the next UTC day', function () {
    claimXResources($this->wallet, ['2']);

    $this->travelTo(now('UTC')->addDay()->startOfDay());

    expect(claimXResources($this->wallet, ['2']))->toBe(['2']);
});

test('keeps wallets apart', function () {
    claimXResources($this->wallet, ['1']);

    expect(claimXResources(Account::factory()->create()->wallet, ['1']))->toBe(['1']);
});

test('refuses to claim outside a transaction', function () {
    DB::shouldReceive('transactionLevel')->once()->andReturn(0);

    XBilledResources::claimUnbilled($this->wallet, XBilledResourceType::Post, ['1'], now());
})->throws(LogicException::class);

test('prune removes rows older than two days', function () {
    $this->travelTo(now('UTC')->subDays(3));
    claimXResources($this->wallet, ['old']);
    $this->travelBack();
    $this->travelTo(now('UTC')->subDays(2));
    claimXResources($this->wallet, ['kept']);
    $this->travelBack();

    $this->artisan(PruneXBilledResources::class)->assertSuccessful();

    expect(XBilledResource::query()->pluck('resource_id')->all())->toBe(['kept']);
});

test('the prune runs daily only while the wallet is on', function () {
    $event = collect(app(Schedule::class)->events())
        ->first(fn (Event $event): bool => Str::contains((string) $event->command, 'wallets:prune-x-billed-resources'));

    expect($event->expression)->toBe('0 0 * * *');

    config(['trypost.wallet.enabled' => true]);
    expect($event->filtersPass(app()))->toBeTrue();

    config(['trypost.wallet.enabled' => false]);
    expect($event->filtersPass(app()))->toBeFalse();
});
