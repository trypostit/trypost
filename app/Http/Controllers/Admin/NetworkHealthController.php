<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\SocialAccount\BuildChannelDistribution;
use App\Actions\Admin\SocialAccount\BuildChannelGrowth;
use App\Actions\Admin\SocialAccount\BuildNetworkHealth;
use App\Actions\Admin\SocialAccount\BuildNetworkPermissions;
use App\Enums\Analytics\DateRangePreset;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Network\IndexNetworkHealthRequest;
use App\Support\Admin\PublishingCounts;
use Inertia\Inertia;
use Inertia\Response;

class NetworkHealthController extends Controller
{
    public function index(IndexNetworkHealthRequest $request): Response
    {
        return Inertia::render('admin/networks/Index', [
            'tab' => $request->string('tab')->toString(),
            'networks' => BuildNetworkHealth::execute(),
            'distribution' => BuildChannelDistribution::execute(),
            'permissions' => BuildNetworkPermissions::execute(),
            'growth' => BuildChannelGrowth::execute($request->dateRange()),
            'alarmingFailureRate' => PublishingCounts::ALARMING_FAILURE_RATE,
            'ranges' => DateRangePreset::admin(),
            ...$request->rangeProps(),
            'filters' => $request->rangeFilters(),
        ]);
    }
}
