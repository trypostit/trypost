<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\Post\BuildPublishingStats;
use App\Enums\Analytics\DateRangePreset;
use App\Enums\SocialAccount\Platform;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Post\IndexPostStatsRequest;
use App\Support\Admin\PublishOutcomes;
use Inertia\Inertia;
use Inertia\Response;

class PostStatsController extends Controller
{
    public function index(IndexPostStatsRequest $request): Response
    {
        return Inertia::render('admin/posts/Index', [
            'stats' => BuildPublishingStats::execute($request->dateRange(), $request->platforms()),
            'networks' => Platform::enabledNetworks(),
            'alarmingFailureRate' => PublishOutcomes::ALARMING_FAILURE_RATE,
            'ranges' => DateRangePreset::admin(),
            ...$request->rangeProps(),
            'filters' => [
                ...$request->rangeFilters(),
                'networks' => $request->networks(),
            ],
        ]);
    }
}
