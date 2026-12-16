<script setup lang="ts">
import { IconTable } from '@tabler/icons-vue';
import { computed } from 'vue';

import AnalyticsSection from '@/components/analytics/workspace/AnalyticsSection.vue';
import InsightsMetricName from '@/components/app/analytics/InsightsMetricName.vue';
import TablePagination from '@/components/app/analytics/TablePagination.vue';
import AccountIdentity from '@/components/app/analytics/workspace/AccountIdentity.vue';
import PerformanceMetricCell from '@/components/app/analytics/workspace/PerformanceMetricCell.vue';
import SortableTable from '@/components/SortableTable.vue';
import { Checkbox } from '@/components/ui/checkbox';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { useYouTubeInsights } from '@/composables/app/insights/useYouTubeInsights';
import {
    PERFORMANCE_METRICS,
    type PerformanceMetric,
    usePerformanceColumns,
} from '@/composables/app/usePerformanceColumns';
import { accountLabel } from '@/lib/app/analyticsAccounts';
import { WORKED_OUT_METRICS } from '@/lib/app/youtubeNames';
import {
    formatNumberCompact,
    formatPercent,
    formatPercentChange,
} from '@/lib/utils';
import type { PerformanceRow, WorkspaceAnalyticsReport } from '@/types/analytics';
import type { SortValue, TableColumn } from '@/types/table';


defineProps<{
    rows: WorkspaceAnalyticsReport['performance'];
    range: WorkspaceAnalyticsReport['range'];
    previousRange: WorkspaceAnalyticsReport['previous_range'];
    filtered?: boolean;
}>();
const { columns: pickedColumns, toggleColumn } = usePerformanceColumns();
const { showsDerivedMetrics } = useYouTubeInsights();

const isShown = (metric: PerformanceMetric): boolean => {
    if (showsDerivedMetrics.value) {
        return true;
    }

    return !WORKED_OUT_METRICS.includes(metric);
};

const columns = computed((): PerformanceMetric[] => pickedColumns.value.filter(isShown));
const choosableMetrics = computed((): PerformanceMetric[] => PERFORMANCE_METRICS.filter(isShown));

const shownChange = (row: PerformanceRow, key: PerformanceMetric): number | null => {
    if (!showsDerivedMetrics.value) {
        return null;
    }

    return row[key].change;
};

const PAGE_SIZE = 10;

type ColumnKey = PerformanceMetric | 'channel';

const isMetric = (key: ColumnKey): key is PerformanceMetric => PERFORMANCE_METRICS.some((metric) => metric === key);

const tableColumns = computed((): TableColumn<ColumnKey>[] => [
    { key: 'channel' },
    ...columns.value.map((metric): TableColumn<ColumnKey> => ({ key: metric, numeric: true })),
]);

const rowKey = (row: PerformanceRow): string => row.social_account_key;

const sortValue = (row: PerformanceRow, key: ColumnKey): SortValue => {
    if (isMetric(key)) {
        return row[key].value;
    }

    return accountLabel(row);
};

const headerLabelKey = (key: ColumnKey): string => {
    if (isMetric(key)) {
        return `analytics.channel.metrics.${key}.label`;
    }

    return 'analytics.dashboard.channel';
};

const display = (row: PerformanceRow, key: PerformanceMetric): string => {
    if (key === 'engagement_rate') {
        return formatPercent(row[key].value);
    }

    return formatNumberCompact(row[key].value);
};

const metricCell = (row: PerformanceRow, key: PerformanceMetric): { value: string; change: number | null; changeLabel: string } => ({
    value: display(row, key),
    change: shownChange(row, key),
    changeLabel: formatPercentChange(row[key].change),
});
</script>

<template>
    <AnalyticsSection
        :title="$t('analytics.dashboard.performance')"
        :info="$t('analytics.insights.about.performance')"
        info-testid="analytics-performance-about"
        :range="range"
        :previous-range="previousRange"
        subtitle-testid="analytics-performance-caption"
        flush
    >
        <template #actions>
        <DropdownMenu>
            <DropdownMenuTrigger as-child>
                <button
                    type="button"
                    class="inline-flex size-8 cursor-pointer items-center justify-center rounded-md text-muted-foreground transition-control hover:bg-accent hover:text-foreground focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring data-[state=open]:bg-accent data-[state=open]:text-foreground"
                    :aria-label="$t('analytics.insights.columns')"
                    :title="$t('analytics.insights.columns')"
                    data-testid="analytics-performance-columns"
                >
                    <IconTable
                        class="size-4"
                        aria-hidden="true"
                    />
                </button>
            </DropdownMenuTrigger>
            <DropdownMenuContent
                align="end"
                class="max-h-[min(28rem,var(--reka-dropdown-menu-content-available-height))] w-64 overflow-y-auto"
                data-testid="analytics-performance-columns-menu"
            >
                <DropdownMenuLabel>
                    {{ $t('analytics.insights.columns') }}
                </DropdownMenuLabel>
                <DropdownMenuItem
                    v-for="metric in choosableMetrics"
                    :key="metric"
                    class="gap-2.5"
                    :disabled="
                        columns.length === 1 &&
                        columns.includes(metric)
                    "
                    :data-testid="`analytics-performance-columns-${metric}`"
                    @select.prevent="toggleColumn(metric)"
                >
                    <Checkbox
                        :model-value="columns.includes(metric)"
                        class="pointer-events-none"
                        tabindex="-1"
                        aria-hidden="true"
                    />
                    <InsightsMetricName
                        :label="`analytics.channel.metrics.${metric}.label`"
                    />
                </DropdownMenuItem>
            </DropdownMenuContent>
        </DropdownMenu>
        </template>
        <div v-if="rows.length === 0" class="px-4 pb-4 sm:px-5 sm:pb-5">
            <div
                data-testid="analytics-performance-empty"
                class="rounded-lg border border-dashed border-border-strong px-5 py-10 text-center text-sm text-muted-foreground"
            >
                {{
                    $t(
                        filtered
                            ? 'analytics.dashboard.filtered_no_posts'
                            : 'analytics.dashboard.no_performance',
                    )
                }}
            </div>
        </div>
        <SortableTable
            v-else
            :columns="tableColumns"
            :rows="rows"
            :row-key="rowKey"
            :sort-value="sortValue"
            default-sort="posts"
            test-id="analytics-performance"
            :page-size="PAGE_SIZE"
        >
            <template #header="{ column }">
                <InsightsMetricName :label="headerLabelKey(column.key)" />
            </template>
            <template #cell-channel="{ row }">
                <AccountIdentity :account="row" with-avatar />
            </template>
            <template #cell="{ row, column }">
                <PerformanceMetricCell v-if="isMetric(column.key)" v-bind="metricCell(row, column.key)" />
            </template>
            <template #pagination="{ page, lastPage, goToPage }">
                <TablePagination
                    :page="page"
                    :last-page="lastPage"
                    test-id-prefix="analytics-performance"
                    @update:page="goToPage"
                />
            </template>
        </SortableTable>
    </AnalyticsSection>
</template>
