<?php

declare(strict_types=1);

use App\Actions\Admin\Quota\BuildXChargeComparison;
use App\Actions\Wallet\ChargeWallet;
use App\Actions\Wallet\RecordWalletEntry;
use App\Actions\Wallet\RefundWalletCharge;
use App\Enums\Admin\QuotaSource;
use App\Enums\Wallet\WalletOperation;
use App\Enums\Wallet\WalletTransactionType;
use App\Jobs\Wallet\CheckWalletBalance;
use App\Models\Wallet;
use App\Models\WalletTransaction;
use App\Support\Admin\Quota\QuotaSnapshot;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;

beforeEach(function (): void {
    config()->set('trypost.self_hosted', false);
    config()->set('admin.quotas.x', ['enabled' => true, 'bearer_token' => 'x-bearer']);
    Queue::fake([CheckWalletBalance::class]);

    $this->day = CarbonImmutable::now('UTC')->startOfDay()->subDay();
    $this->wallet = Wallet::factory()->create();

    $this->travelTo($this->day->addHour());
    DB::transaction(fn () => app(RecordWalletEntry::class)->execute(Wallet::query()->lockForUpdate()->findOrFail($this->wallet->id), WalletTransactionType::TopUp, 10_000_000));
});

function chargeOn(Wallet $wallet, CarbonImmutable $at, WalletOperation $operation, int $quantity = 1): WalletTransaction
{
    test()->travelTo($at);

    return app(ChargeWallet::class)->execute($wallet->account, $operation, $quantity);
}

test('a day compares the X charges net of refunds with what X counted', function () {
    $reads = chargeOn($this->wallet, $this->day->addHours(2), WalletOperation::XPostRead, 100);
    chargeOn($this->wallet, $this->day->addHours(3), WalletOperation::XPostCreateWithUrl);
    chargeOn($this->wallet, $this->day->addDay()->addHour(), WalletOperation::XPostRead, 10);
    $this->travelTo($this->day->addDay()->addHours(2));
    app(RefundWalletCharge::class)->execute($reads, 40 * WalletOperation::XPostRead->priceMicros(), 'partial');
    QuotaSnapshot::put(QuotaSource::X, ['usage' => ['daily_project_usage' => [['date' => $this->day->toDateString(), 'usage' => 70]]]]);

    expect(BuildXChargeComparison::execute([$this->day->toDateString()]))->toBe([[
        'date' => $this->day->toDateString(),
        'charged_micros' => 60 * 5_000 + 200_000,
        'charged_read_micros' => 60 * 5_000,
        'x_debited_micros' => 70 * 5_000,
        'charged' => '$0.50',
        'charged_reads' => '$0.30',
        'x_debited' => '$0.35',
        'difference' => '-$0.05',
    ]]);
});

test('without X configured only the charges show', function () {
    chargeOn($this->wallet, $this->day->addHours(2), WalletOperation::XPostRead, 2);
    config()->set('admin.quotas.x.bearer_token', null);
    QuotaSnapshot::put(QuotaSource::X, ['usage' => ['daily_project_usage' => [['date' => $this->day->toDateString(), 'usage' => 70]]]]);

    expect(collect(BuildXChargeComparison::execute([$this->day->toDateString()]))->sole())
        ->toMatchArray(['charged_micros' => 10_000, 'x_debited_micros' => null, 'x_debited' => null, 'difference' => null]);
});

test('a day X did not report counts as nothing read', function () {
    QuotaSnapshot::put(QuotaSource::X, ['usage' => ['daily_project_usage' => []]]);

    expect(collect(BuildXChargeComparison::execute([$this->day->toDateString()]))->sole())
        ->toMatchArray(['charged_micros' => 0, 'x_debited_micros' => 0]);
});

test('the quotas page sends the comparison for every day of the range', function () {
    $this->actingAs(admin())
        ->get(route('admin.quotas.index', ['range' => '7d']))
        ->assertInertia(fn (AssertableInertia $page) => $page->has('xCharges', 7));
});
