<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\Post\BuildPublishingStats;
use App\Actions\Analytics\ResolveAnalyticsDateRange;
use App\Actions\Analytics\ResolveAnalyticsRangePreset;
use App\Enums\Analytics\DateRangePreset;
use App\Enums\SocialAccount\Platform;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Post\IndexPostStatsRequest;
use App\Support\Admin\PublishOutcomes;
use Inertia\Inertia;
use Inertia\Response;

class PostStatsController extends Controller
{
    public function index(IndexPostStatsRequest $request, ResolveAnalyticsRangePreset $presets, ResolveAnalyticsDateRange $dateRange): Response
    {
        $timezone = $request->user()->timezone;
        ['range' => $preset, 'selection' => $selection] = $presets->selection($request->validated(), $timezone);
        $bounds = ['min' => now($timezone)->subDays(IndexPostStatsRequest::MAX_DAYS_BACK)->toDateString(), 'max' => now($timezone)->toDateString()];
        $range = $dateRange->execute($bounds, $selection);

        return Inertia::render('admin/posts/Index', [
            'stats' => BuildPublishingStats::execute($range, $request->platforms()),
            'networks' => Platform::enabledNetworks(),
            'alarmingFailureRate' => PublishOutcomes::ALARMING_FAILURE_RATE,
            'ranges' => DateRangePreset::admin(),
            'range' => $range->toArray(),
            'bounds' => $bounds,
            'filters' => [
                'range' => $preset,
                ...$range->toArray(),
                'networks' => $request->networks(),
            ],
        ]);
    }
}
