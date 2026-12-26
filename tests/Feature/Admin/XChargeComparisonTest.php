<?php

declare(strict_types=1);

use App\Actions\Admin\Quota\BuildXChargeComparison;
use App\Actions\Wallet\ChargeWallet;
use App\Actions\Wallet\RecordWalletEntry;
use App\Enums\Admin\QuotaSource;
use App\Enums\Wallet\ChargeOutcome;
use App\Enums\Wallet\Operation;
use App\Enums\Wallet\TransactionType;
use App\Jobs\Wallet\CheckWalletBalance;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\Admin\Quota\QuotaSnapshot;
use App\Support\Wallet\WalletLock;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    config()->set('trypost.wallet.enabled', true);
    config()->set('admin.quotas.x', ['enabled' => true, 'bearer_token' => 'x-bearer']);
    Queue::fake([CheckWalletBalance::class]);

    $this->day = CarbonImmutable::now('UTC')->startOfDay()->subDay();
    $this->wallet = Wallet::factory()->create();

    $this->travelTo($this->day->addHour());
    creditWallet($this->wallet, 10_000_000);
});

function chargeOn(Wallet $wallet, CarbonImmutable $at, Operation $operation, int $quantity = 1): WalletTransaction
{
    test()->travelTo($at);

    return app(ChargeWallet::class)->execute($wallet->account, $operation, $quantity);
}

test('a day compares the X charges net of refunds with what X counted', function (): void {
    $readCharge = chargeOn($this->wallet, $this->day->addHours(2), Operation::XPostRead, 100);
    chargeOn($this->wallet, $this->day->addHours(3), Operation::XPostCreateWithLink);
    chargeOn($this->wallet, $this->day->addDay()->addHour(), Operation::XPostRead, 10);
    $this->travelTo($this->day->addDay()->addHours(2));
    refundWalletCharge($readCharge, 40 * Operation::XPostRead->priceMicros(), ChargeOutcome::Partial);
    QuotaSnapshot::put(QuotaSource::X, ['usage' => ['daily_project_usage' => [['date' => $this->day->toDateString(), 'usage' => 70]]]]);

    expect(BuildXChargeComparison::execute([$this->day->toDateString()]))->toBe([[
        'date' => $this->day->toDateString(),
        'charged_micros' => 60 * 5_000 + 200_000,
        'charged_reads_micros' => 60 * 5_000,
        'x_debited_micros' => 70 * 5_000,
        'difference_micros' => -10 * 5_000,
        'charged' => '$0.50',
        'charged_reads' => '$0.30',
        'x_debited' => '$0.35',
        'difference' => '-$0.05',
    ]]);
});

test('a reconcile adjustment for reads counts with the read charges, while an admin credit does not count', function (): void {
    $this->travelTo($this->day->addHours(2));
    WalletLock::run($this->wallet->id, function (Wallet $wallet): void {
        app(RecordWalletEntry::class)->execute($wallet, TransactionType::Adjustment, -5_000, ['operation' => Operation::XPostRead, 'unit_price_micros' => 5_000]);
        app(RecordWalletEntry::class)->execute($wallet, TransactionType::Adjustment, 3_000_000, ['meta' => ['reason' => 'Goodwill']]);
    });

    expect(collect(BuildXChargeComparison::execute([$this->day->toDateString()]))->sole())
        ->toMatchArray(['charged_micros' => 5_000, 'charged_reads_micros' => 5_000]);
});

test('without X configured the page shows only the charges', function (): void {
    chargeOn($this->wallet, $this->day->addHours(2), Operation::XPostRead, 2);
    config()->set('admin.quotas.x.bearer_token', null);
    QuotaSnapshot::put(QuotaSource::X, ['usage' => ['daily_project_usage' => [['date' => $this->day->toDateString(), 'usage' => 70]]]]);

    $this->actingAs(admin())
        ->get(route('admin.quotas.index', ['range' => '7d', 'tab' => 'x']))
        ->assertInertia(fn (AssertableInertia $page) => $page->loadDeferredProps(fn (AssertableInertia $reload) => $reload
            ->where('x', fn (Collection $days): bool => $days->firstWhere('date', $this->day->toDateString()) === [
                'date' => $this->day->toDateString(),
                'charged_micros' => 10_000,
                'charged_reads_micros' => 10_000,
                'x_debited_micros' => null,
                'difference_micros' => null,
                'charged' => '$0.01',
                'charged_reads' => '$0.01',
                'x_debited' => null,
                'difference' => null,
            ])));
});

test('a day X did not report shows no X count', function (): void {
    QuotaSnapshot::put(QuotaSource::X, ['usage' => ['daily_project_usage' => []]]);

    expect(collect(BuildXChargeComparison::execute([$this->day->toDateString()]))->sole())
        ->toMatchArray(['charged_micros' => 0, 'x_debited_micros' => null, 'x_debited' => null, 'difference_micros' => null, 'difference' => null]);
});

test('the quotas page loads the comparison for every day of the range after it shows', function (array $tab): void {
    $this->actingAs(admin())
        ->get(route('admin.quotas.index', ['range' => '7d', ...$tab]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('comparesCharges', true)
            ->missing('x')
            ->loadDeferredProps(fn (AssertableInertia $reload) => $reload->has('x', 7)));
})->with([
    'no tab asked for' => [[]],
    'the X tab' => [['tab' => 'x']],
    'a tab the page does not have' => [['tab' => 'stale']],
]);

test('the YouTube tab leaves the X comparison out', function (): void {
    $this->actingAs(admin())
        ->get(route('admin.quotas.index', ['range' => '7d', 'tab' => 'youtube']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->missing('x')
            ->missing('deferredProps'));
});

test('with the wallet off the quotas page neither compares charges nor waits for them', function (): void {
    config()->set('trypost.wallet.enabled', false);

    $this->actingAs(admin())
        ->get(route('admin.quotas.index', ['range' => '7d', 'tab' => 'x']))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('comparesCharges', false)
            ->missing('x')
            ->reload(fn (AssertableInertia $reload) => $reload->missing('x'), only: 'x'));
});
