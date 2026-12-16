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
use App\Enums\SocialAccount\Platform;
use App\Http\Controllers\Controller;
use App\Http\Requests\App\Insights\AnalyticsReportRequest;
use App\Http\Requests\App\Insights\DownloadInsightsRequest;
use App\Http\Resources\App\PublicationDetailResource;
use App\Models\AnalyticsAccountDailySnapshot;
use App\Models\AnalyticsPublication;
use App\Models\SocialAccount;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Analytics\InsightsExportWriter;
use App\Support\Analytics\SyncCadence;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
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

        $period = $presets->selection($request->validated(), $request->user()->timezone);
        $channelSelection = $channelFilter->execute($workspace, $request->collect('channels'));
        ['channels' => $channels, 'selected' => $selectedChannels, 'keys' => $channelKeys] = $channelSelection;
        $filter = PublicationFilter::labelsFrom($request->safe());
        $single = $selectedChannels->count() === 1 ? $selectedChannels->first() : null;

        return Inertia::render('app/insights/Index', [
            'channelOptions' => $channels,
            'canTurnOnInsights' => fn (): bool => $this->canTurnOnInsights($request->user(), $channels),
            'labels' => fn () => $workspace->labels()->orderBy('name')->get(['id', 'name', 'color']),
            'availableMetrics' => $single === null ? null : $availableMetrics->handle($single, data_get($channelKeys, $single->id)),
            'sync' => SyncCadence::toArray(),
            'postingActivity' => Inertia::defer(fn (): array => $postingActivity->execute(
                $workspace,
                $analytics->keys($channelKeys),
                $request->user()->timezone,
                $filter,
            ), 'activity'),
            'report' => fn (): array => $this->report($analytics, $request, $period, $channelSelection, $filter),
        ]);
    }

    /**
     * @param  list<array{id: string, insights_off: bool}>  $channels
     */
    private function canTurnOnInsights(User $user, array $channels): bool
    {
        $channelId = data_get(collect($channels)->firstWhere('insights_off', true), 'id');

        if (blank($channelId)) {
            return false;
        }

        return $user->can('toggleXAnalytics', $user->currentWorkspace->socialAccounts()->findOrFail($channelId));
    }

    /**
     * @param  array{range: string, selection: array{start?: string, end?: string, observed_through?: string, timezone: string}, clamped: bool}  $period
     * @param  array{selected: EloquentCollection<int, SocialAccount>, keys: array<string, string>|null}  $channelSelection
     * @return array<string, mixed>
     */
    private function report(BuildWorkspaceAnalyticsReport $analytics, AnalyticsReportRequest $request, array $period, array $channelSelection, PublicationFilter $filter): array
    {
        $report = $analytics->forSelection(
            $request->user()->currentWorkspace,
            data_get($period, 'selection'),
            data_get($channelSelection, 'keys'),
            data_get($period, 'clamped'),
            weekStart: $request->user()->week_starts_on,
            filter: $filter,
        );

        return [
            ...$report,
            'filters' => [
                'range' => data_get($period, 'range'),
                'start' => data_get($report, 'range.start'),
                'end' => data_get($report, 'range.end'),
                'channels' => data_get($channelSelection, 'selected')->pluck('id')->all(),
                'labels' => $filter->labelIds,
                'untagged' => $filter->untagged,
            ],
        ];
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
        ['channels' => $channels, 'selected' => $selected, 'keys' => $channelKeys] = $channelFilter->execute($workspace, $request->collect('channels'));
        $channelKeys = $this->exportableKeys($workspace, $channels, $selected, $channelKeys);
        abort_if($channelKeys === [] && filled($channels), HttpResponse::HTTP_FORBIDDEN);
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

    /**
     * @param  list<array{id: string, platform: string, analytics_key: string}>  $channels
     * @param  EloquentCollection<int, SocialAccount>  $selected
     * @param  array<string, string>|null  $keys
     * @return array<string, string>|null
     */
    private function exportableKeys(Workspace $workspace, array $channels, EloquentCollection $selected, ?array $keys): ?array
    {
        $inView = collect($channels);

        if ($selected->isNotEmpty()) {
            $inView = $inView->whereIn('id', $selected->modelKeys());
        }

        $exportable = $inView->filter(fn (array $channel): bool => Platform::from(data_get($channel, 'platform'))->allowsInsightsExport());

        if ($exportable->count() === $inView->count()) {
            return $keys;
        }

        $exportableKeys = $exportable->pluck('analytics_key', 'id')->all();

        if ($selected->isNotEmpty()) {
            return $exportableKeys;
        }

        return [...$exportableKeys, ...$this->exportableHistoryKeys($workspace, collect($channels)->pluck('analytics_key'))];
    }

    /**
     * @param  Collection<int, string>  $connectedKeys
     * @return array<string, string>
     */
    private function exportableHistoryKeys(Workspace $workspace, Collection $connectedKeys): array
    {
        $exportablePlatforms = collect(Platform::cases())->filter(fn (Platform $platform): bool => $platform->allowsInsightsExport());

        return collect([AnalyticsPublication::class, AnalyticsAccountDailySnapshot::class])
            ->flatMap(fn (string $model) => $model::query()
                ->whereBelongsTo($workspace)
                ->whereIn('platform', $exportablePlatforms)
                ->whereNotIn('social_account_key', $connectedKeys)
                ->distinct()
                ->pluck('social_account_key'))
            ->unique()
            ->mapWithKeys(fn (string $key): array => [$key => $key])
            ->all();
    }

    public function publication(Request $request, string $publication, ReadPublicationAnalytics $analytics): PublicationDetailResource
    {
        $workspace = $request->user()->currentWorkspace;
        $this->authorize('view', $workspace);

        return PublicationDetailResource::make($analytics->latestForWorkspacePublication($workspace, $publication));
    }
}
