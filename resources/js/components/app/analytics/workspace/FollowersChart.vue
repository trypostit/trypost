<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';

import MetricChange from '@/components/analytics/MetricChange.vue';
import AnalyticsSection from '@/components/analytics/workspace/AnalyticsSection.vue';
import InsightsMetricName from '@/components/app/analytics/InsightsMetricName.vue';
import ShareChartButton from '@/components/app/analytics/ShareChartButton.vue';
import AnalyticsModeToggle from '@/components/app/analytics/workspace/AnalyticsModeToggle.vue';
import FollowerHistoryLineChart from '@/components/app/analytics/workspace/charts/FollowerHistoryLineChart.vue';
import SocialAccountMetricBarChart from '@/components/app/analytics/workspace/charts/SocialAccountMetricBarChart.vue';
import type { ChartTooltipDetail } from '@/components/ui/chart';
import { useYouTubeInsights } from '@/composables/app/insights/useYouTubeInsights';
import date from '@/date';
import {
    FOLLOWERS_ROWS,
    followersNet,
    followersShareOption,
    shareRangeLabel,
    withoutChanges,
} from '@/lib/app/insightsShare';
import type { ShareMetricOption } from '@/lib/app/shareCard';
import {
    formatCountChange,
    formatFullNumber,
    formatNumberCompact,
    formatPercentChange,
    formatSignedNumber,
} from '@/lib/utils';
import type {
    AccountMetricRow,
    FollowersChartMode,
    WorkspaceAnalyticsReport,
} from '@/types/analytics';


const { nameKey, showsDerivedMetrics } = useYouTubeInsights();

const props = defineProps<{
    followers: WorkspaceAnalyticsReport['followers'];
    range: WorkspaceAnalyticsReport['range'];
    colors: Record<string, string>;
    filtered?: boolean;
    channelFiltered?: boolean;
    totalChannels?: number;
}>();
const mode = ref<FollowersChartMode>('bar');
const buttons = [
    {
        mode: 'bar',
        label: 'analytics.dashboard.chart_bar',
        test: 'followers-bar',
    },
    {
        mode: 'line',
        label: 'analytics.dashboard.chart_line',
        test: 'followers-line',
    },
    {
        mode: 'growth',
        label: 'analytics.dashboard.chart_growth',
        test: 'followers-growth',
    },
] as const;

/** A change's tone in the tooltip: green for a gain, red for a loss, none when flat. */
const changeTone = (change: number): ChartTooltipDetail['tone'] => {
    if (change > 0) {
        return 'up';
    }

    if (change < 0) {
        return 'down';
    }

    return undefined;
};

const changeLabel = (change: number): string => {
    if (change < 0) {
        return trans('analytics.dashboard.followers_lost_in_range');
    }

    return trans('analytics.dashboard.followers_gained_in_range');
};

/** What a channel gained or lost over the period, with its share of where it started when it started above zero. */
const changeDetail = (change: number, start: number): ChartTooltipDetail => {
    const label = changeLabel(change);
    const value = formatSignedNumber(change);

    if (start <= 0) {
        return { label, value, tone: changeTone(change) };
    }

    return {
        label,
        value: `${value} (${formatPercentChange((change / start) * 100)})`,
        tone: changeTone(change),
    };
};

/** The tooltip's rows under a channel in Bar view: where it started, and what it gained or lost. */
const barDetail = (index: number): ChartTooltipDetail[] => {
    const account = props.followers.accounts[index];
    const change = account?.net ?? null;

    if (mode.value !== 'bar' || !account || account.value === null || change === null) {
        return [];
    }

    if (!showsDerivedMetrics.value) {
        return [];
    }

    const start = account.value - change;

    return [
        {
            label: trans('analytics.dashboard.followers_at_start'),
            value: formatFullNumber(start),
        },
        changeDetail(change, start),
    ];
};
/** One bar per channel with its number: its followers (Bar) or its change over the period (Growth); none in Line. */
type BarChart = {
    rows: AccountMetricRow[];
    formatValue: (value: number | null) => string;
};

const barChart = computed((): BarChart | null => {
    if (mode.value === 'line') {
        return null;
    }

    const rows = FOLLOWERS_ROWS[mode.value];

    return {
        rows: props.followers.accounts.map((account) => ({
            account,
            value: rows.value(account),
        })),
        formatValue: rows.format,
    };
});
/** Whether the card has followers to share: channels with a reading, and their total. */
const canShare = computed(
    (): boolean =>
        props.followers.accounts.length > 0 && props.followers.total !== null,
);
/** What the period added or took away across every channel, as the share card shows it. */
const net = computed((): number | null => {
    if (!showsDerivedMetrics.value) {
        return null;
    }

    return followersNet(props.followers);
});
const shownChannels = computed(() =>
    props.channelFiltered &&
    props.totalChannels &&
    props.followers.accounts.length < props.totalChannels
        ? props.followers.accounts.length
        : null,
);
const rangeLabel = computed(() => date.formatDayMonthYearRange(props.range));
/** The period the share card names, with the channels it counts when filtered. */
const shareRange = (): string =>
    shareRangeLabel(rangeLabel.value, shownChannels.value, props.totalChannels);
const buildShareOption = (): ShareMetricOption => {
    const option = followersShareOption(
        trans(nameKey('analytics.dashboard.followers')),
        props.followers,
        shareRange(),
        mode.value,
        props.colors,
    );

    if (showsDerivedMetrics.value) {
        return option;
    }

    return withoutChanges(option);
};
</script>

<template>
    <AnalyticsSection
        :title="$t(nameKey('analytics.dashboard.followers'))"
        :info="$t(nameKey('analytics.insights.about.followers'))"
        info-testid="analytics-followers-about"
        :range="shownChannels === null ? range : undefined"
        :subtitle="
            shownChannels === null
                ? undefined
                : $t('analytics.insights.channels_shown', {
                      range: rangeLabel,
                      shown: String(shownChannels),
                      total: String(totalChannels),
                  })
        "
        subtitle-testid="analytics-followers-subtitle"
    >
        <template #actions>
            <AnalyticsModeToggle
                v-model="mode"
                label="analytics.dashboard.followers_chart_mode"
                :options="buttons"
            />
            <ShareChartButton
                v-if="canShare"
                :range="shareRange()"
                :build="buildShareOption"
                test-id="share-followers"
            />
        </template>

        <div
            v-if="followers.accounts.length === 0"
            data-testid="analytics-followers-empty"
            class="rounded-lg border border-dashed border-border-strong px-5 py-12 text-center text-sm text-muted-foreground"
        >
            {{
                $t(
                    filtered
                        ? nameKey('analytics.dashboard.filtered_no_followers')
                        : nameKey('analytics.dashboard.no_follower_data'),
                )
            }}
        </div>
        <div v-else class="min-w-0">
            <div class="mb-5 grid gap-1">
                <div class="flex flex-wrap items-baseline gap-2">
                    <span
                        class="font-heading text-[28px] leading-[35px] font-medium text-foreground tabular-nums"
                        >{{ formatNumberCompact(followers.total) }}</span
                    >
                    <InsightsMetricName
                        class="text-sm text-muted-foreground"
                        label="analytics.dashboard.total_followers"
                    />
                </div>
                <MetricChange
                    v-if="net !== null"
                    class="justify-self-start"
                    data-testid="analytics-followers-change"
                    :change="net"
                    :label="formatCountChange(net)"
                />
            </div>
            <div class="min-w-0">
                <FollowerHistoryLineChart
                    v-if="mode === 'line'"
                    :accounts="followers.accounts"
                    :series="followers.series"
                    :colors="colors"
                />
                <SocialAccountMetricBarChart
                    v-else-if="barChart"
                    :rows="barChart.rows"
                    :colors="colors"
                    :detail="barDetail"
                    :format-value="barChart.formatValue"
                />
            </div>
        </div>
    </AnalyticsSection>
</template>
