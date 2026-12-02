<?php

declare(strict_types=1);

namespace App\Http\Controllers\App;

use App\Actions\Analytics\BuildInsightsExport;
use App\Actions\Analytics\BuildPostingActivity;
use App\Actions\Analytics\BuildWorkspaceAnalyticsReport;
use App\Actions\Analytics\ListAvailableChannelMetrics;
use App\Actions\Analytics\ReadPublicationAnalytics;
use App\Actions\Analytics\ResolveAnalyticsChannelFilter;
use App\Actions\Analytics\ResolveAnalyticsRangePreset;
use App\Dto\Analytics\PublicationFilter;
use App\Enums\Analytics\ExportFormat;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\Insights\AnalyticsReportRequest;
use App\Http\Requests\App\Insights\DownloadInsightsRequest;
use App\Http\Resources\App\PublicationDetailResource;
use App\Support\Analytics\InsightsExportWriter;
use App\Support\Analytics\SyncCadence;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class InsightsController extends Controller
{
    public function index(
        AnalyticsReportRequest $request,
        BuildWorkspaceAnalyticsReport $analytics,
        ResolveAnalyticsRangePreset $presets,
        ResolveAnalyticsChannelFilter $channelFilter,
        ListAvailableChannelMetrics $availableMetrics,
        BuildPostingActivity $postingActivity,
    ): Response {
        $workspace = $request->user()->currentWorkspace;
        $this->authorize('view', $workspace);

        ['range' => $range, 'selection' => $selection, 'clamped' => $clamped] = $presets->selection($request->validated(), $request->user()->timezone);
        ['channels' => $channels, 'selected' => $selectedChannels, 'keys' => $channelKeys] = $channelFilter->execute($workspace, $request->collect('channels'));
        $filter = PublicationFilter::labelsFrom($request->safe());
        $single = $selectedChannels->count() === 1 ? $selectedChannels->first() : null;

        return Inertia::render('app/insights/Index', [
            'channelOptions' => $channels,
            'labels' => fn () => $workspace->labels()->orderBy('name')->get(['id', 'name', 'color']),
            'availableMetrics' => $single === null ? null : $availableMetrics->handle($single, data_get($channelKeys, $single->id)),
            'sync' => SyncCadence::toArray(),
            'postingActivity' => Inertia::defer(fn (): array => $postingActivity->execute(
                $workspace,
                $analytics->keys($channelKeys),
                $request->user()->timezone,
                $filter,
            ), 'activity'),
            'report' => function () use ($analytics, $workspace, $selection, $channelKeys, $clamped, $request, $filter, $range, $selectedChannels): array {
                $report = $analytics->forSelection($workspace, $selection, $channelKeys, $clamped, weekStart: $request->user()->week_starts_on, filter: $filter);

                return [
                    ...$report,
                    'filters' => [
                        'range' => $range,
                        'start' => data_get($report, 'range.start'),
                        'end' => data_get($report, 'range.end'),
                        'channels' => $selectedChannels->pluck('id')->all(),
                        'labels' => $filter->labelIds,
                        'untagged' => $filter->untagged,
                    ],
                ];
            },
        ]);
    }

    public function download(
        DownloadInsightsRequest $request,
        string $format,
        BuildWorkspaceAnalyticsReport $analytics,
        BuildInsightsExport $export,
        ResolveAnalyticsRangePreset $presets,
        ResolveAnalyticsChannelFilter $channelFilter,
    ): StreamedResponse {
        $workspace = $request->user()->currentWorkspace;
        $this->authorize('view', $workspace);

        $format = ExportFormat::from($format);
        $timezone = $request->user()->timezone;
        ['selection' => $selection, 'clamped' => $clamped] = $presets->selection($request->validated(), $timezone);
        ['keys' => $channelKeys] = $channelFilter->execute($workspace, $request->collect('channels'));
        $accountKeys = $analytics->keys($channelKeys);
        ['bounds' => $bounds, 'range' => $current] = $analytics->resolveRange($workspace, $selection, $accountKeys, $clamped);
        $report = $analytics->forRange($workspace, $current, $bounds, $channelKeys, $request->user()->week_starts_on, PublicationFilter::labelsFrom($request->safe()));
        $sections = $export->execute($workspace, $report, $current, $accountKeys, $timezone);
        $filename = 'trypost-insights-'.now($timezone)->toDateString().".{$format->value}";

        return response()->streamDownload(function () use ($format, $sections): void {
            $stream = fopen('php://output', 'wb');
            InsightsExportWriter::write($format, $sections, $stream);
            fclose($stream);
        }, $filename, ['Content-Type' => $format->contentType()]);
    }

    public function publication(Request $request, string $publication, ReadPublicationAnalytics $analytics): PublicationDetailResource
    {
        $workspace = $request->user()->currentWorkspace;
        $this->authorize('view', $workspace);

        return PublicationDetailResource::make($analytics->latestForWorkspacePublication($workspace, $publication));
    }
}
