<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\Quota\BuildQuotaUsage;
use App\Actions\Admin\Quota\BuildXChargeComparison;
use App\Actions\Analytics\ResolveAnalyticsDateRange;
use App\Actions\Analytics\ResolveAnalyticsRangePreset;
use App\Enums\Analytics\DateRangePreset;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Quota\IndexQuotaRequest;
use Inertia\Inertia;
use Inertia\Response;

class QuotaController extends Controller
{
    public function index(IndexQuotaRequest $request, ResolveAnalyticsRangePreset $presets, ResolveAnalyticsDateRange $dateRange): Response
    {
        $timezone = IndexQuotaRequest::TIMEZONE;
        ['range' => $preset, 'selection' => $selection] = $presets->selection($request->validated(), $timezone);
        $bounds = ['min' => now($timezone)->subDays(IndexQuotaRequest::MAX_DAYS_BACK)->toDateString(), 'max' => now($timezone)->toDateString()];
        $range = $dateRange->execute($bounds, $selection);
        $quotas = BuildQuotaUsage::execute($range);

        return Inertia::render('admin/quotas/Index', [
            'tab' => $request->string('tab')->toString(),
            'quotas' => $quotas,
            'x' => fn (): array => BuildXChargeComparison::execute($range->calendarDays(), BuildQuotaUsage::xReadsByDay($quotas)),
            'ranges' => DateRangePreset::admin(),
            'range' => $range->toArray(),
            'bounds' => $bounds,
            'filters' => ['range' => $preset, ...$range->toArray()],
        ]);
    }
}
