<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

import PublishOutcomesTable from '@/components/admin/posts/PublishOutcomesTable.vue';
import BarListSection from '@/components/admin/shared/BarListSection.vue';
import EmptyMessage from '@/components/admin/shared/EmptyMessage.vue';
import PostsOverTimeChart from '@/components/admin/shared/PostsOverTimeChart.vue';
import StatGrid from '@/components/admin/shared/StatGrid.vue';
import AnalyticsSection from '@/components/analytics/workspace/AnalyticsSection.vue';
import PlatformLogo from '@/components/PlatformLogo.vue';
import SortableTable from '@/components/SortableTable.vue';
import { Badge } from '@/components/ui/badge';
import { getPlatformLabel } from '@/composables/usePlatformLogo';
import { errorCategoryLabel } from '@/lib/admin/errorCategories';
import { countOrZero, percentOf } from '@/lib/admin/format';
import { createdViaLabel, publishingStats, failureRateClass } from '@/lib/admin/publishing';
import { filled } from '@/lib/helpers';
import { formatFullNumber, formatPercent } from '@/lib/utils';
import { index as postsIndex } from '@/routes/admin/posts';
import type { AdminPublishingStats } from '@/types/admin/posts';
import type { AdminStat, BarListRow } from '@/types/admin/shared';
import type { BucketResolution } from '@/types/analytics';
import type { ErrorCategory } from '@/types/error-category';
import type { PlatformValue } from '@/types/platform';
import type { TableColumn } from '@/types/table';

const props = defineProps<{
    stats: AdminPublishingStats;
    alarmingFailureRate: number;
    networks: PlatformValue[];
    subtitle: string;
}>();

const CHART_TITLES: Record<BucketResolution, string> = {
    daily: 'Posts per day',
    weekly: 'Posts per week',
    monthly: 'Posts per month',
};

const chartTitle = computed((): string => CHART_TITLES[props.stats.chart.resolution]);

const summary = computed((): AdminStat[] => publishingStats(props.stats.totals));

const NETWORK_COLUMN: TableColumn = { key: 'label', label: 'Network' };

const TYPE_COLUMN: TableColumn = { key: 'type', label: 'Post type' };

const ERROR_COLUMNS: TableColumn[] = [
    { key: 'network_label', label: 'Network' },
    { key: 'message', label: 'Error' },
    { key: 'count', label: 'Posts', numeric: true },
];

const rowKey = (row: { key: string }): string => row.key;

const rateClass = (rate: number): string => failureRateClass(rate, props.alarmingFailureRate);

const failedUrl = (networks: PlatformValue[], category: ErrorCategory): string =>
    postsIndex.url({ query: { tab: 'failed', networks, categories: [category] } });

const networkRows = computed(() =>
    props.stats.networks.map((network) => ({
        ...network,
        key: network.network,
        label: getPlatformLabel(network.network),
    })),
);

const typeRows = computed(() =>
    props.stats.content_types.map((type) => ({
        ...type,
        key: `${type.platform}-${type.content_type}`,
        type: `${type.platform_label} · ${type.label}`,
    })),
);

const errorRows = computed(() =>
    props.stats.top_errors.map((error) => ({
        ...error,
        key: `${error.platform}-${error.message}`,
        network_label: getPlatformLabel(error.platform),
        href: failedUrl([error.network], error.category),
    })),
);

const categoryRows = computed((): BarListRow[] =>
    props.stats.categories.map(({ category, count }) => ({
        key: category,
        label: errorCategoryLabel(category),
        count,
        href: failedUrl(props.networks, category),
        barClass: 'bg-destructive/70',
    })),
);

const totalSent = computed(() =>
    props.stats.created_via.reduce((sum, row) => sum + row.published + row.failed, 0),
);

const createdViaRows = computed((): BarListRow[] =>
    props.stats.created_via.map((row) => ({
        key: row.created_via,
        label: createdViaLabel(row.created_via),
        count: row.published,
        barPercent: percentOf(row.published + row.failed, totalSent.value),
    })),
);

const failureRates = computed(
    (): Record<string, number> => Object.fromEntries(props.stats.created_via.map((row) => [row.created_via, row.failure_rate])),
);

const failureRateOf = (row: BarListRow): number => countOrZero(failureRates.value, row.key);

const hasNetworks = computed(() => filled(props.stats.networks));
const hasTypes = computed(() => filled(props.stats.content_types));
const hasErrors = computed(() => filled(props.stats.top_errors));
</script>

<template>
    <div class="flex flex-col gap-6" data-testid="admin-publishing">
        <AnalyticsSection title="Summary" :subtitle="subtitle" flush>
            <StatGrid :stats="summary" />
        </AnalyticsSection>

        <AnalyticsSection :title="chartTitle" :subtitle="subtitle">
            <PostsOverTimeChart v-if="hasNetworks" :chart="stats.chart" />
            <EmptyMessage
                v-else
                variant="chart"
                test-id="admin-publishing-empty"
            >
                Nothing was published in this period.
            </EmptyMessage>
        </AnalyticsSection>

        <AnalyticsSection
            title="By network"
            :subtitle="subtitle"
            flush
        >
            <EmptyMessage v-if="!hasNetworks" variant="section"
                >No posts in this period.</EmptyMessage
            >
            <PublishOutcomesTable
                v-else
                :name-column="NETWORK_COLUMN"
                :rows="networkRows"
                :row-key="rowKey"
                :alarming-failure-rate="alarmingFailureRate"
                test-id="admin-publishing-networks"
            >
                <template #name="{ row }">
                    <span class="flex items-center gap-2.5">
                        <PlatformLogo :platform="row.network" size="xs" />
                        <span class="text-sm font-medium text-foreground">{{
                            row.label
                        }}</span>
                    </span>
                </template>
            </PublishOutcomesTable>
        </AnalyticsSection>

        <div class="grid gap-6 lg:grid-cols-2">
            <BarListSection
                title="Failures by cause"
                subtitle="Click a cause to see its posts"
                :rows="categoryRows"
                label-class="w-32"
                empty="No failures in this period."
                test-id="admin-publishing-categories"
            />

            <BarListSection
                title="By origin"
                subtitle="Where the posts were made: share of posts, published, failure rate"
                :rows="createdViaRows"
                label-class="w-28"
                empty="No posts in this period."
                test-id="admin-publishing-origins"
            >
                <template #value="{ row }">
                    <span
                        class="w-16 shrink-0 text-right text-sm font-medium text-foreground tabular-nums"
                        >{{ formatFullNumber(row.count) }}</span
                    >
                    <span
                        class="w-12 shrink-0 text-right text-xs tabular-nums"
                        :class="rateClass(failureRateOf(row))"
                        title="Failure rate"
                        >{{
                            formatPercent(failureRateOf(row), 1)
                        }}</span
                    >
                </template>
            </BarListSection>
        </div>

        <AnalyticsSection
            title="By post type"
            :subtitle="subtitle"
            flush
        >
            <EmptyMessage v-if="!hasTypes" variant="section"
                >No posts in this period.</EmptyMessage
            >
            <PublishOutcomesTable
                v-else
                :name-column="TYPE_COLUMN"
                :rows="typeRows"
                :row-key="rowKey"
                :alarming-failure-rate="alarmingFailureRate"
                test-id="admin-publishing-types"
            >
                <template #name="{ row }">
                    <span class="flex items-center gap-2.5">
                        <PlatformLogo :platform="row.platform" size="xs" />
                        <span class="text-sm font-medium text-foreground">{{
                            row.type
                        }}</span>
                    </span>
                </template>
            </PublishOutcomesTable>
        </AnalyticsSection>

        <AnalyticsSection
            title="Most frequent errors"
            :subtitle="subtitle"
            flush
        >
            <EmptyMessage v-if="!hasErrors" variant="section"
                >No failures in this period.</EmptyMessage
            >
            <SortableTable
                v-else
                :columns="ERROR_COLUMNS"
                :rows="errorRows"
                :row-key="rowKey"
                default-sort="count"
                test-id="admin-publishing-errors"
            >
                <template #cell-network_label="{ row }">
                    <span class="flex items-center gap-2.5">
                        <PlatformLogo :platform="row.platform" size="xs" />
                        <span
                            class="text-sm font-medium whitespace-nowrap text-foreground"
                            >{{ row.network_label }}</span
                        >
                    </span>
                </template>
                <template #cell-message="{ row }">
                    <Link
                        :href="row.href"
                        class="group flex flex-col gap-1"
                    >
                        <Badge variant="destructive-subtle" class="w-fit">{{
                            errorCategoryLabel(row.category)
                        }}</Badge>
                        <span
                            class="line-clamp-2 text-sm text-foreground group-hover:underline"
                            >{{ row.message }}</span
                        >
                    </Link>
                </template>
                <template #cell-count="{ row }">
                    <span class="text-sm font-medium text-foreground">{{
                        formatFullNumber(row.count)
                    }}</span>
                </template>
            </SortableTable>
        </AnalyticsSection>
    </div>
</template>
