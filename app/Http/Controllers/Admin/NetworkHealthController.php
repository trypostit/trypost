<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\SocialAccount\BuildChannelDistribution;
use App\Actions\Admin\SocialAccount\BuildChannelGrowth;
use App\Actions\Admin\SocialAccount\BuildNetworkHealth;
use App\Actions\Admin\SocialAccount\BuildNetworkPermissions;
use App\Actions\Analytics\ResolveAnalyticsDateRange;
use App\Actions\Analytics\ResolveAnalyticsRangePreset;
use App\Enums\Analytics\DateRangePreset;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Network\IndexNetworkHealthRequest;
use App\Support\Admin\PublishOutcomes;
use Inertia\Inertia;
use Inertia\Response;

class NetworkHealthController extends Controller
{
    public function index(IndexNetworkHealthRequest $request, ResolveAnalyticsRangePreset $presets, ResolveAnalyticsDateRange $dateRange): Response
    {
        $timezone = $request->user()->timezone;
        ['range' => $preset, 'selection' => $selection] = $presets->selection($request->validated(), $timezone);
        $bounds = ['min' => now($timezone)->subDays(IndexNetworkHealthRequest::MAX_DAYS_BACK)->toDateString(), 'max' => now($timezone)->toDateString()];
        $range = $dateRange->execute($bounds, $selection);

        return Inertia::render('admin/networks/Index', [
            'tab' => $request->string('tab')->toString(),
            'networks' => BuildNetworkHealth::execute(),
            'distribution' => BuildChannelDistribution::execute(),
            'permissions' => BuildNetworkPermissions::execute(),
            'growth' => BuildChannelGrowth::execute($range),
            'alarmingFailureRate' => PublishOutcomes::ALARMING_FAILURE_RATE,
            'ranges' => DateRangePreset::admin(),
            'range' => $range->toArray(),
            'bounds' => $bounds,
            'filters' => ['range' => $preset, ...$range->toArray()],
        ]);
    }
}
