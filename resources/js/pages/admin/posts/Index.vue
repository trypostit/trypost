<script setup lang="ts">
import { Head, Link, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

import PublishingCountsTable from '@/components/admin/posts/PublishingCountsTable.vue';
import AdminBarList from '@/components/admin/shared/AdminBarList.vue';
import AdminEmptyState from '@/components/admin/shared/AdminEmptyState.vue';
import AdminPublishingBarChart from '@/components/admin/shared/AdminPublishingBarChart.vue';
import AdminStatGrid from '@/components/admin/shared/AdminStatGrid.vue';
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
import { percentOf } from '@/lib/admin/format';
import { createdViaLabel, publishingStats } from '@/lib/admin/publishing';
import { filled } from '@/lib/helpers';
import { formatFullNumber, formatPercent } from '@/lib/utils';
import { index as postsIndex } from '@/routes/admin/posts';
import { index as failedIndex } from '@/routes/admin/posts/failed';
import type { AdminPublishingStats } from '@/types/admin/posts';
import type {
    AdminBarRow,
    AdminStat,
} from '@/types/admin/shared';
import type { AnalyticsFilters, AnalyticsRangePreset, DateRange } from '@/types/analytics';
import type { TableColumn } from '@/types/table';

const props = defineProps<{
    ranges: Exclude<AnalyticsRangePreset, 'custom'>[];
    alarmingFailureRate: number;
    stats: AdminPublishingStats;
    networks: string[];
    range: DateRange;
    bounds: { min: string | null; max: string | null };
    filters: AnalyticsFilters & { networks: string[] };
}>();

const selectedNetworks = ref<string[]>([...props.filters.networks]);

const networkQuery = computed(
    (): Record<string, string[]> => ({
        networks: selectedNetworks.value,
    }),
);

watch(
    selectedNetworks,
    () => {
        router.get(
            postsIndex.url({ mergeQuery: networkQuery.value }),
            {},
            { preserveState: true, preserveScroll: true, replace: true },
        );
    },
    { deep: true },
);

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

const rateClass = (rate: number): string => {
    if (rate >= props.alarmingFailureRate) {
        return 'text-destructive';
    }

    return 'text-foreground';
};

const totalSent = computed(() =>
    props.stats.created_via.reduce(
        (sum, row) => sum + row.published + row.failed,
        0,
    ),
);

const createdViaRows = computed((): AdminBarRow[] =>
    props.stats.created_via.map((row) => ({
        key: row.created_via,
        label: createdViaLabel(row.created_via),
        count: row.published,
        barPercent: percentOf(row.published + row.failed, totalSent.value),
    })),
);

const createdViaFailureRate = (row: AdminBarRow): number => {
    const counts = props.stats.created_via.find(
        (candidate) => candidate.created_via === row.key,
    );

    if (filled(counts)) {
        return counts.failure_rate;
    }

    return 0;
};

const typeRows = computed(() =>
    props.stats.content_types.map((type) => ({
        ...type,
        type: `${type.platform_label} · ${type.label}`,
    })),
);

const typeKey = (row: { platform: string; content_type: string }): string =>
    `${row.platform}-${row.content_type}`;

const failedUrl = (query: Record<string, string | string[]>): string =>
    failedIndex.url({ query });

const categoryUrl = (category: string): string =>
    failedUrl({ ...networkQuery.value, category });

const errorUrl = (row: { network: string; category: string }): string =>
    failedUrl({ networks: [row.network], category: row.category });

const categoryRows = computed((): AdminBarRow[] =>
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

const networkKey = (row: { network: string }): string => row.network;
const errorKey = (row: { platform: string; message: string }): string =>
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
                <AdminStatGrid :stats="summary" />
            </AnalyticsSection>

            <AnalyticsSection title="Posts per day" :subtitle="rangeSubtitle">
                <AdminPublishingBarChart v-if="hasNetworks" :days="stats.days" />
                <AdminEmptyState
                    v-else
                    variant="chart"
                    test-id="admin-publishing-empty"
                >
                    Nothing was published in this period.
                </AdminEmptyState>
            </AnalyticsSection>

            <AnalyticsSection
                title="By network"
                :subtitle="rangeSubtitle"
                flush
            >
                <AdminEmptyState v-if="!hasNetworks" variant="section"
                    >No posts in this period.</AdminEmptyState
                >
                <PublishingCountsTable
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
                </PublishingCountsTable>
            </AnalyticsSection>

            <div class="grid gap-6 lg:grid-cols-2">
                <AdminBarList
                    title="Failures by cause"
                    subtitle="Click a cause to see its posts"
                    :rows="categoryRows"
                    label-class="w-32"
                    empty="No failures in this period."
                    test-id="admin-publishing-categories"
                />

                <AdminBarList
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
                </AdminBarList>
            </div>

            <AnalyticsSection
                title="By post type"
                :subtitle="rangeSubtitle"
                flush
            >
                <AdminEmptyState v-if="!hasTypes" variant="section"
                    >No posts in this period.</AdminEmptyState
                >
                <PublishingCountsTable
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
                </PublishingCountsTable>
            </AnalyticsSection>

            <AnalyticsSection
                title="Most frequent errors"
                :subtitle="rangeSubtitle"
                flush
            >
                <AdminEmptyState v-if="!hasErrors" variant="section"
                    >No failures in this period.</AdminEmptyState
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
