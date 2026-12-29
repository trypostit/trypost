<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { IconChartBar, IconChartBarOff } from '@tabler/icons-vue';
import { computed, ref, watch } from 'vue';

import AnalyticsRangePresets from '@/components/analytics/AnalyticsRangePresets.vue';
import ChannelMetricsCard from '@/components/app/analytics/channel/ChannelMetricsCard.vue';
import ChannelPublicationTable from '@/components/app/analytics/channel/ChannelPublicationTable.vue';
import PostTypeFilter from '@/components/app/analytics/channel/PostTypeFilter.vue';
import InsightsExportMenu from '@/components/app/analytics/InsightsExportMenu.vue';
import InsightsSyncStatus from '@/components/app/analytics/InsightsSyncStatus.vue';
import PostingActivityCard from '@/components/app/analytics/PostingActivityCard.vue';
import ImportCoverage from '@/components/app/analytics/workspace/ImportCoverage.vue';
import SummaryCards from '@/components/app/analytics/workspace/SummaryCards.vue';
import ChannelInsightsPermissionNotice from '@/components/app/channels/ChannelInsightsPermissionNotice.vue';
import XAnalyticsEmpty from '@/components/app/channels/XAnalyticsEmpty.vue';
import XAnalyticsNotice from '@/components/app/channels/XAnalyticsNotice.vue';
import EmptyState from '@/components/app/EmptyState.vue';
import LabelFilter from '@/components/app/labels/LabelFilter.vue';
import PublishHeader from '@/components/app/publish/PublishHeader.vue';
import XBalanceWarning from '@/components/app/XBalanceWarning.vue';
import { useXChannelSwitchBalance } from '@/composables/app/channels/useXChannelSwitchBalance';
import { provideInsightsPlatforms } from '@/composables/app/insights/useYouTubeInsights';
import { useAnalyticsCoveragePoll } from '@/composables/app/useAnalyticsCoveragePoll';
import { useBalanceReloadOnFocus } from '@/composables/app/useBalanceReloadOnFocus';
import { getPlatformLabel } from '@/composables/usePlatformLogo';
import AppLayout from '@/layouts/AppLayout.vue';
import { accountLabel } from '@/lib/app/analyticsAccounts';
import { showsPostTypeFilter } from '@/lib/app/channelInsights';
import { insights } from '@/routes/app/channels';
import type {
    AnalyticsReport,
    ChannelInsightsFilters,
    ChannelMetricSeries,
    ChannelPublicationPage,
    ContentTypeOption,
    InsightsSyncCadence,
    PostingActivity,
    SummaryMetric,
} from '@/types/analytics';
import { channelName } from '@/types/app/channel';
import type { PublishChannel } from '@/types/app/publish';
import type { XAnalyticsEstimate } from '@/types/app/x-analytics';
import { GatedFeature } from '@/types/channel-permission';
import { Platform } from '@/types/platform';

/** The analytics features whose missing scope this page warns about. */
const INSIGHTS_FEATURES = [
    GatedFeature.Followers,
    GatedFeature.PostInsights,
    GatedFeature.PostHistory,
];

const props = defineProps<{
    channel: PublishChannel;
    supported: boolean;
    xAnalyticsEstimate: XAnalyticsEstimate | null;
    hasStoredXReads: boolean;
    xReadsUnfunded: boolean;
    report?: AnalyticsReport;
    filters?: ChannelInsightsFilters;
    availableMetrics?: SummaryMetric[];
    sortableMetrics?: SummaryMetric[];
    publications?: ChannelPublicationPage;
    sync?: InsightsSyncCadence;
    labels?: { id: string; name: string; color: string }[];
    contentTypes?: ContentTypeOption[];
    metricSeries?: ChannelMetricSeries;
    postingActivity?: PostingActivity;
}>();

useAnalyticsCoveragePoll(() => props.report?.coverage, {
    firstDay: () => props.report?.bounds.min,
    only: [
        'availableMetrics',
        'publications',
        'filters',
        'metricSeries',
        'postingActivity',
        'xReadsUnfunded',
        'walletStatus',
    ],
});

const isXAnalyticsOff = computed(
    (): boolean => !props.channel.analytics_enabled,
);
const xAnalyticsEmptyEstimate = computed((): XAnalyticsEstimate | null => {
    if (!isXAnalyticsOff.value) {
        return null;
    }

    if (props.hasStoredXReads) {
        return null;
    }

    return props.xAnalyticsEstimate;
});
const xAnalyticsNoticeEstimate = computed((): XAnalyticsEstimate | null => {
    if (!isXAnalyticsOff.value) {
        return null;
    }

    if (!props.hasStoredXReads) {
        return null;
    }

    return props.xAnalyticsEstimate;
});

const unfundedXWallet = useXChannelSwitchBalance(
    () => props.xReadsUnfunded,
    () => props.channel.analytics_enabled,
);

useBalanceReloadOnFocus(['xReadsUnfunded', 'walletStatus'], unfundedXWallet);

const url = computed(() => insights.url(props.channel.id));

const onlyYouTube = computed((): boolean => {
    if (props.channel.platform === Platform.YouTube) {
        return true;
    }

    return false;
});

provideInsightsPlatforms(computed((): string[] => [props.channel.platform]));
/** The channel as the share cards name it: its name or handle, else its network. */
const shareChannel = computed((): string =>
    accountLabel({
        name: props.channel.display_name,
        username: props.channel.username,
        platform: props.channel.platform,
    }),
);
const selectedLabelIds = ref<string[]>(props.filters?.labels ?? []);
const selectedUntagged = ref<boolean>(props.filters?.untagged ?? false);
const selectedTypes = ref<string[]>(props.filters?.types ?? []);
const showsTypeFilter = computed(
    () =>
        showsPostTypeFilter(props.channel.platform) ||
        selectedTypes.value.length > 0,
);
const publicationFilters = computed(
    (): Record<string, string | string[]> => ({
        ...(selectedLabelIds.value.length
            ? { labels: selectedLabelIds.value }
            : {}),
        ...(selectedUntagged.value ? { untagged: '1' } : {}),
        ...(selectedTypes.value.length ? { types: selectedTypes.value } : {}),
    }),
);
const keep = computed((): Record<string, string | string[]> => {
    if (!props.filters) {
        return {};
    }

    const { period, sort } = props.filters;

    return { period, sort, ...publicationFilters.value };
});
const exportQuery = computed((): Record<string, string | string[]> => {
    if (!props.filters) {
        return {};
    }

    const { range, start, end } = props.filters;

    return {
        range,
        ...(range === 'custom' ? { start, end } : {}),
        ...publicationFilters.value,
    };
});

const applyFilters = (): void => {
    if (!props.filters) {
        return;
    }

    const { range, start, end } = props.filters;

    router.get(
        url.value,
        {
            range,
            ...(range === 'custom' ? { start, end } : {}),
            ...keep.value,
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
        },
    );
};

const sameIds = (left: string[], right: string[]): boolean =>
    left.length === right.length && left.every((id) => right.includes(id));

watch(
    () => props.filters,
    (filters) => {
        if (!filters) {
            return;
        }

        if (!sameIds(selectedLabelIds.value, filters.labels)) {
            selectedLabelIds.value = [...filters.labels];
        }

        if (selectedUntagged.value !== filters.untagged) {
            selectedUntagged.value = filters.untagged;
        }

        if (!sameIds(selectedTypes.value, filters.types)) {
            selectedTypes.value = [...filters.types];
        }
    },
);

watch(selectedLabelIds, applyFilters, { deep: true });
watch(selectedUntagged, applyFilters);
watch(selectedTypes, applyFilters, { deep: true });
</script>

<template>
    <Head
        :title="
            $t('analytics.channel.page_title', {
                channel: channelName(channel),
            })
        "
    />

    <AppLayout full-width>
        <template #header>
            <PublishHeader :channel="channel" />
        </template>

        <div
            class="flex min-h-full min-w-0 shrink-0 flex-col gap-6 px-4 pt-6 pb-10 md:px-8"
            data-testid="channel-insights"
        >
            <header
                class="sticky top-0 z-20 -mx-4 -mt-6 flex min-w-0 flex-col gap-2 bg-card px-4 pt-6 md:-mx-8 md:px-8"
                data-testid="insights-page-header"
            >
                <div class="flex min-w-0 items-center justify-between gap-4">
                    <h2
                        class="font-heading text-xl leading-tight font-medium text-foreground"
                    >
                        {{ $t('analytics.channel.title') }}
                    </h2>
                    <div
                        v-if="supported && report && sync"
                        class="flex shrink-0 items-center gap-2"
                    >
                        <InsightsSyncStatus
                            :cadence="sync"
                            :coverage="report.coverage"
                        />
                        <InsightsExportMenu
                            :query="exportQuery"
                            :channel-id="channel.id"
                            :unavailable="onlyYouTube"
                        />
                    </div>
                </div>
                <div
                    v-if="report && filters"
                    class="flex min-h-12 min-w-0 items-center justify-between gap-2 border-b border-border-strong pt-2 pb-3"
                    data-testid="insights-toolbar"
                >
                    <AnalyticsRangePresets
                        :filters="filters"
                        :bounds="report.bounds"
                        :url="url"
                        :range="report.range"
                        :keep="keep"
                    />
                    <div
                        class="flex shrink-0 items-center gap-2"
                        data-testid="insights-publication-filters"
                    >
                        <LabelFilter
                            v-model="selectedLabelIds"
                            v-model:untagged="selectedUntagged"
                            :labels="labels ?? []"
                            test-id="insights-label"
                            sheet-below-sm
                        />
                        <PostTypeFilter
                            v-if="showsTypeFilter"
                            v-model="selectedTypes"
                            :types="contentTypes ?? []"
                        />
                    </div>
                </div>
            </header>

            <ChannelInsightsPermissionNotice
                v-if="supported"
                :channel="channel"
                :features="INSIGHTS_FEATURES"
            />

            <XAnalyticsNotice
                v-if="xAnalyticsNoticeEstimate"
                :channel="channel"
                :estimate="xAnalyticsNoticeEstimate"
            />

            <XBalanceWarning
                v-if="unfundedXWallet"
                :wallet="unfundedXWallet"
                message-group="channels.x_analytics.unfunded"
                test-id-prefix="x-analytics-unfunded"
                data-testid="x-analytics-unfunded"
            />

            <EmptyState
                v-if="!supported"
                data-testid="insights-unsupported"
                :icon="IconChartBarOff"
                :title="$t('analytics.channel.unsupported_title')"
                :description="
                    $t('analytics.channel.unsupported_body', {
                        network: getPlatformLabel(channel.platform),
                    })
                "
            />

            <XAnalyticsEmpty
                v-else-if="xAnalyticsEmptyEstimate"
                :channel="channel"
                :estimate="xAnalyticsEmptyEstimate"
            />

            <template v-else-if="report">
                <ImportCoverage :coverage="report.coverage" />

                <EmptyState
                    v-if="!report.bounds.min"
                    data-testid="insights-no-data"
                    :icon="IconChartBar"
                    :title="$t('analytics.dashboard.no_data_title')"
                    :description="$t('analytics.dashboard.no_data_body')"
                />

                <template v-else>
                    <SummaryCards
                        :report="report"
                        :available-metrics="availableMetrics ?? []"
                        subtitle-testid="insights-range-caption"
                        :network="getPlatformLabel(channel.platform)"
                        :channel="shareChannel"
                    />
                    <ChannelPublicationTable
                        v-if="filters"
                        :key="channel.platform"
                        :report="report"
                        :filters="filters"
                        :publications="publications"
                        :available-metrics="availableMetrics ?? []"
                        :sortable-metrics="sortableMetrics ?? []"
                        :url="url"
                        :platform="channel.platform"
                    />
                    <ChannelMetricsCard
                        :series="metricSeries"
                        :channel="shareChannel"
                    />
                    <PostingActivityCard
                        :activity="postingActivity"
                        :channel="shareChannel"
                    />
                </template>
            </template>
        </div>
    </AppLayout>
</template>
