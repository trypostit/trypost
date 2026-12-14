<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\Quota\BuildQuotaUsage;
use App\Actions\Admin\Quota\BuildXChargeComparison;
use App\Actions\Analytics\ResolveAnalyticsDateRange;
use App\Actions\Analytics\ResolveAnalyticsRangePreset;
use App\Dto\Analytics\DateRange;
use App\Enums\Admin\QuotaSource;
use App\Enums\Analytics\DateRangePreset;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Quota\IndexQuotaRequest;
use App\Support\Wallet\WalletBilling;
use Inertia\DeferProp;
use Inertia\Inertia;
use Inertia\OptionalProp;
use Inertia\Response;

class QuotaController extends Controller
{
    public function index(IndexQuotaRequest $request, ResolveAnalyticsRangePreset $presets, ResolveAnalyticsDateRange $dateRange): Response
    {
        $timezone = IndexQuotaRequest::TIMEZONE;
        ['range' => $preset, 'selection' => $selection] = $presets->selection($request->validated(), $timezone);
        $bounds = ['min' => now($timezone)->subDays(IndexQuotaRequest::MAX_DAYS_BACK)->toDateString(), 'max' => now($timezone)->toDateString()];
        $range = $dateRange->execute($bounds, $selection);

        return Inertia::render('admin/quotas/Index', [
            'tab' => $request->string('tab')->toString(),
            'quotas' => fn (): array => BuildQuotaUsage::execute($range),
            'comparesCharges' => WalletBilling::isEnabled(),
            ...$this->chargeComparisonProps($request, $range),
            'ranges' => DateRangePreset::admin(),
            'range' => $range->toArray(),
            'bounds' => $bounds,
            'filters' => ['range' => $preset, ...$range->toArray()],
        ]);
    }

    /**
     * X is the first tab, so its comparison loads unless another tab of the page is asked for.
     *
     * @return array<string, DeferProp|OptionalProp>
     */
    private function chargeComparisonProps(IndexQuotaRequest $request, DateRange $range): array
    {
        if (! WalletBilling::isEnabled()) {
            return [];
        }

        $comparison = fn (): array => BuildXChargeComparison::execute($range->calendarDays());

        if (QuotaSource::tryFrom($request->string('tab')->toString()) === QuotaSource::YouTube) {
            return [QuotaSource::X->value => Inertia::optional($comparison)];
        }

        return [QuotaSource::X->value => Inertia::defer($comparison)];
    }
}
