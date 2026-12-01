<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\Account\BuildChurnRisk;
use App\Actions\Admin\Account\BuildUsageOverview;
use App\Actions\Admin\Account\CountAccountActivity;
use App\Actions\Admin\Account\ListTopAccounts;
use App\Actions\Analytics\ResolveAnalyticsDateRange;
use App\Actions\Analytics\ResolveAnalyticsRangePreset;
use App\Dto\Admin\Account\AccountActivity;
use App\Dto\Analytics\DateRange;
use App\Enums\Analytics\DateRangePreset;
use App\Http\Controllers\Concerns\LoadsTabProps;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\User\IndexUserInsightsRequest;
use Inertia\Inertia;
use Inertia\Response;

class UserInsightsController extends Controller
{
    use LoadsTabProps;

    public function index(IndexUserInsightsRequest $request, ResolveAnalyticsRangePreset $presets, ResolveAnalyticsDateRange $dateRange): Response
    {
        $timezone = $request->user()->timezone;
        ['range' => $preset, 'selection' => $selection] = $presets->selection($request->validated(), $timezone);
        $bounds = ['min' => now($timezone)->subDays(IndexUserInsightsRequest::MAX_DAYS_BACK)->toDateString(), 'max' => now($timezone)->toDateString()];
        $range = $dateRange->execute($bounds, $selection);

        return Inertia::render('admin/users/Insights', [
            'tab' => $request->string('tab')->toString(),
            'overview' => fn (): array => BuildUsageOverview::execute($this->activity($range)),
            ...$this->tabProps($request, [
                'top' => fn (): array => ListTopAccounts::execute($this->activity($range)),
                'churn' => fn (): array => BuildChurnRisk::execute($this->activity($range)),
            ]),
            'ranges' => DateRangePreset::admin(),
            'range' => $range->toArray(),
            'bounds' => $bounds,
            'filters' => ['range' => $preset, ...$range->toArray()],
        ]);
    }

    private function activity(DateRange $range): AccountActivity
    {
        return once(fn (): AccountActivity => CountAccountActivity::execute($range));
    }
}
