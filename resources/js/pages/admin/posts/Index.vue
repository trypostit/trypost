<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

import PublishOutcomesTable from '@/components/admin/posts/PublishOutcomesTable.vue';
import BarListSection from '@/components/admin/shared/BarListSection.vue';
import EmptyMessage from '@/components/admin/shared/EmptyMessage.vue';
import PostsPerDayChart from '@/components/admin/shared/PostsPerDayChart.vue';
import StatGrid from '@/components/admin/shared/StatGrid.vue';
import AnalyticsRangePresets from '@/components/analytics/AnalyticsRangePresets.vue';
import AnalyticsSection from '@/components/analytics/workspace/AnalyticsSection.vue';
import NetworkFilter from '@/components/NetworkFilter.vue';
import PlatformLogo from '@/components/PlatformLogo.vue';
import SortableTable from '@/components/SortableTable.vue';
import { Badge } from '@/components/ui/badge';
import { getPlatformLabel } from '@/composables/usePlatformLogo';
import date from '@/date';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { errorCategoryLabel } from '@/lib/admin/errorCategories';
import { countOrZero, percentOf } from '@/lib/admin/format';
import { createdViaLabel, publishingStats, failureRateClass } from '@/lib/admin/publishing';
import { filled } from '@/lib/helpers';
import { formatFullNumber, formatPercent } from '@/lib/utils';
import { index as postsIndex } from '@/routes/admin/posts';
import { index as failedIndex } from '@/routes/admin/posts/failed';
import type { AdminPublishingStats, ErrorCategory } from '@/types/admin/posts';
import type {
    BarListRow,
    AdminStat, AdminRangeProps } from '@/types/admin/shared';
import type { AnalyticsFilters } from '@/types/analytics';
import type { PlatformValue } from '@/types/platform';
import type { TableColumn } from '@/types/table';

const props = defineProps<
    AdminRangeProps & {
        alarmingFailureRate: number;
        stats: AdminPublishingStats;
        networks: PlatformValue[];
        filters: AnalyticsFilters & { networks: PlatformValue[] };
    }
>();

const selectedNetworks = ref<PlatformValue[]>([...props.filters.networks]);

const networkQuery = computed(
    (): Record<string, string[]> => ({
        networks: selectedNetworks.value,
    }),
);

const reloadStats = (): void => {
    router.get(postsIndex.url({ mergeQuery: networkQuery.value }), {}, {
        only: ['stats', 'filters'],
        preserveState: true,
        preserveScroll: true,
        replace: true,
    });
};

watch(selectedNetworks, reloadStats, { deep: true });

const summary = computed((): AdminStat[] => publishingStats(props.stats.totals));

const rangeSubtitle = computed((): string =>
    date.formatDayMonthYearRange(props.range),
);

const NETWORK_COLUMN: TableColumn = { key: 'label', label: 'Network' };

const ERROR_COLUMNS: TableColumn[] = [
    { key: 'network_label', label: 'Network' },
    { key: 'message', label: 'Error' },
    { key: 'count', label: 'Posts', numeric: true },
];

const TYPE_COLUMN: TableColumn = { key: 'type', label: 'Post type' };

const rateClass = (rate: number): string => failureRateClass(rate, props.alarmingFailureRate);

const totalSent = computed(() =>
    props.stats.created_via.reduce(
        (sum, row) => sum + row.published + row.failed,
        0,
    ),
);

const createdViaRows = computed((): BarListRow[] =>
    props.stats.created_via.map((row) => ({
        key: row.created_via,
        label: createdViaLabel(row.created_via),
        count: row.published,
        barPercent: percentOf(row.published + row.failed, totalSent.value),
    })),
);

const failureRateByCreatedVia = computed(
    (): Record<string, number> => Object.fromEntries(props.stats.created_via.map((row) => [row.created_via, row.failure_rate])),
);

const createdViaFailureRate = (row: BarListRow): number => countOrZero(failureRateByCreatedVia.value, row.key);

const typeRows = computed(() =>
    props.stats.content_types.map((type) => ({
        ...type,
        type: `${type.platform_label} · ${type.label}`,
    })),
);

const typeKey = (row: { platform: PlatformValue; content_type: string }): string =>
    `${row.platform}-${row.content_type}`;

const failedUrl = (query: Record<string, string | string[]>): string =>
    failedIndex.url({ query });

const categoryUrl = (category: ErrorCategory): string =>
    failedUrl({ ...networkQuery.value, category });

const errorUrl = (row: { network: PlatformValue; category: ErrorCategory }): string =>
    failedUrl({ networks: [row.network], category: row.category });

const categoryRows = computed((): BarListRow[] =>
    props.stats.categories.map((category) => ({
        key: category.category,
        label: errorCategoryLabel(category.category),
        count: category.count,
        href: categoryUrl(category.category),
        barClass: 'bg-destructive/70',
    })),
);

const hasTypes = computed(() => filled(props.stats.content_types));

const networkRows = computed(() =>
    props.stats.networks.map((network) => ({
        ...network,
        label: getPlatformLabel(network.network),
    })),
);

const errorRows = computed(() =>
    props.stats.top_errors.map((error) => ({
        ...error,
        network_label: getPlatformLabel(error.platform),
    })),
);

const networkKey = (row: { network: PlatformValue }): string => row.network;
const errorKey = (row: { platform: PlatformValue; message: string }): string =>
    `${row.platform}-${row.message}`;

const hasNetworks = computed(() => filled(props.stats.networks));
const hasErrors = computed(() => filled(props.stats.top_errors));
</script>

<template>
    <Head title="Publishing" />

    <AdminLayout
        title="Publishing"
        description="What TryPost sent to the networks, across every workspace."
    >
        <div class="flex flex-col gap-6" data-testid="admin-publishing">
            <div
                class="flex min-w-0 flex-wrap items-center justify-between gap-2 border-b border-border-strong pb-3"
                data-testid="admin-publishing-toolbar"
            >
                <AnalyticsRangePresets
                    :presets="ranges"
                    :filters="filters"
                    :bounds="bounds"
                    :url="postsIndex.url()"
                    :range="range"
                    :keep="networkQuery"
                />
                <NetworkFilter
                    v-model="selectedNetworks"
                    :networks="networks"
                    test-id="admin-posts-network"
                    sheet-below-sm
                />
            </div>
            <AnalyticsSection title="Summary" :subtitle="rangeSubtitle" flush>
                <StatGrid :stats="summary" />
            </AnalyticsSection>

            <AnalyticsSection title="Posts per day" :subtitle="rangeSubtitle">
                <PostsPerDayChart v-if="hasNetworks" :days="stats.days" />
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
                :subtitle="rangeSubtitle"
                flush
            >
                <EmptyMessage v-if="!hasNetworks" variant="section"
                    >No posts in this period.</EmptyMessage
                >
                <PublishOutcomesTable
                    v-else
                    :name-column="NETWORK_COLUMN"
                    :rows="networkRows"
                    :row-key="networkKey"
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
                            :class="rateClass(createdViaFailureRate(row))"
                            title="Failure rate"
                            >{{
                                formatPercent(createdViaFailureRate(row), 1)
                            }}</span
                        >
                    </template>
                </BarListSection>
            </div>

            <AnalyticsSection
                title="By post type"
                :subtitle="rangeSubtitle"
                flush
            >
                <EmptyMessage v-if="!hasTypes" variant="section"
                    >No posts in this period.</EmptyMessage
                >
                <PublishOutcomesTable
                    v-else
                    :name-column="TYPE_COLUMN"
                    :rows="typeRows"
                    :row-key="typeKey"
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
                :subtitle="rangeSubtitle"
                flush
            >
                <EmptyMessage v-if="!hasErrors" variant="section"
                    >No failures in this period.</EmptyMessage
                >
                <SortableTable
                    v-else
                    :columns="ERROR_COLUMNS"
                    :rows="errorRows"
                    :row-key="errorKey"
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
                            :href="errorUrl(row)"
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
    </AdminLayout>
</template>
