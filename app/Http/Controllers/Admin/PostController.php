<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Actions\Admin\Post\BuildPublishingStats;
use App\Actions\Admin\Post\ListFailedPosts;
use App\Actions\Admin\Post\ListPublishedPosts;
use App\Actions\Analytics\ResolveAnalyticsDateRange;
use App\Actions\Analytics\ResolveAnalyticsRangePreset;
use App\Enums\Analytics\DateRangePreset;
use App\Enums\SocialAccount\Platform;
use App\Http\Controllers\Concerns\LoadsTabProps;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\Post\IndexPostRequest;
use App\Http\Resources\Admin\FailedPostDetailResource;
use App\Http\Resources\Admin\PublishedPostResource;
use App\Support\Admin\PublishOutcomes;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Inertia\Inertia;
use Inertia\Response;

class PostController extends Controller
{
    use LoadsTabProps;

    public function index(IndexPostRequest $request, ResolveAnalyticsRangePreset $presets, ResolveAnalyticsDateRange $dateRange): Response
    {
        $timezone = $request->user()->timezone;
        ['range' => $preset, 'selection' => $selection] = $presets->selection($request->validated(), $timezone);
        $bounds = ['min' => now($timezone)->subDays(IndexPostRequest::MAX_DAYS_BACK)->toDateString(), 'max' => now($timezone)->toDateString()];
        $range = $dateRange->execute($bounds, $selection);
        $pageSize = (int) config('app.pagination.default');

        $lists = $this->tabScrollProps($request, [
            'published' => fn (): AnonymousResourceCollection => PublishedPostResource::collection(
                ListPublishedPosts::execute($request->platforms())->paginate($pageSize, pageName: 'published_page'),
            ),
            'failed' => fn (): AnonymousResourceCollection => FailedPostDetailResource::collection(
                ListFailedPosts::execute($request->platforms(), $request->categories())->paginate($pageSize, pageName: 'failed_page'),
            ),
        ]);
        $insights = fn (): array => BuildPublishingStats::execute($range, $request->platforms(), $request->user()->week_starts_on);

        return Inertia::render('admin/posts/Index', [
            'tab' => $request->string('tab')->toString(),
            'insights' => filled($lists) ? Inertia::optional($insights) : $insights,
            ...$lists,
            'categories' => fn (): array => ListFailedPosts::categoryCounts($request->platforms()),
            'networks' => Platform::enabledNetworks(),
            'alarmingFailureRate' => PublishOutcomes::ALARMING_FAILURE_RATE,
            'ranges' => DateRangePreset::admin(),
            'range' => $range->toArray(),
            'bounds' => $bounds,
            'filters' => [
                'range' => $preset,
                ...$range->toArray(),
                'networks' => $request->networks(),
                'categories' => collect($request->categories())->map->value->all(),
            ],
        ]);
    }
}
