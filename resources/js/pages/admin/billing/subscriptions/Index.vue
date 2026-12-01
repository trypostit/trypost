<script setup lang="ts">
import { Head, router } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

import SubscriptionsChurnTab from '@/components/admin/billing/subscriptions/SubscriptionsChurnTab.vue';
import SubscriptionsOverviewTab from '@/components/admin/billing/subscriptions/SubscriptionsOverviewTab.vue';
import SubscriptionsTableTab from '@/components/admin/billing/subscriptions/SubscriptionsTableTab.vue';
import AnalyticsRangePresets from '@/components/analytics/AnalyticsRangePresets.vue';
import PageTabs from '@/components/PageTabs.vue';
import { Skeleton } from '@/components/ui/skeleton';
import SettingsSearch from '@/components/settings/SettingsSearch.vue';
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs';
import date from '@/date';
import debounce from '@/debounce';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { countOrZero } from '@/lib/admin/format';
import { filled } from '@/lib/helpers';
import { formatFullNumber } from '@/lib/utils';
import { index as subscriptionsIndex } from '@/routes/admin/billing/subscriptions';
import type { AdminNetMrr, AdminSubscription, AdminSubscriptionChurn, AdminSubscriptionOverview, SubscriptionStatusFilter } from '@/types/admin/billing';
import type { ScrollPage } from '@/types/admin/shared';
import type { AnalyticsFilters, AnalyticsRangePreset, DateRange } from '@/types/analytics';

type SubscriptionsTab = 'overview' | 'subscriptions' | 'churn';

const TABS: SubscriptionsTab[] = ['overview', 'subscriptions', 'churn'];

const TAB_LABELS: Record<SubscriptionsTab, string> = {
    overview: 'Overview',
    subscriptions: 'Subscriptions',
    churn: 'Churn',
};

const STATUS_FILTERS: { value: SubscriptionStatusFilter; label: string }[] = [
    { value: 'all', label: 'All' },
    { value: 'active', label: 'Active' },
    { value: 'cancelling', label: 'Cancelling' },
    { value: 'past_due', label: 'Past due' },
    { value: 'trialing', label: 'Trialing' },
    { value: 'canceled', label: 'Canceled' },
];

const props = defineProps<{
    tab: string;
    overview: AdminSubscriptionOverview;
    netMrr?: AdminNetMrr;
    churn?: AdminSubscriptionChurn;
    subscriptions: ScrollPage<AdminSubscription>;
    range: DateRange;
    ranges: Exclude<AnalyticsRangePreset, 'custom'>[];
    bounds: { min: string | null; max: string | null };
    filters: AnalyticsFilters & { status: SubscriptionStatusFilter; search: string };
    statusCounts: Partial<Record<SubscriptionStatusFilter, number>>;
}>();

const showsRange = (openTab: SubscriptionsTab): boolean => openTab !== 'subscriptions';


const rangeSubtitle = computed(
    (): string => date.formatDayMonthYearRange(props.range),
);

const searchQuery = ref(props.filters.search);

const searchParam = (): string | null => {
    if (filled(searchQuery.value)) {
        return searchQuery.value;
    }

    return null;
};

const status = ref<SubscriptionStatusFilter>(props.filters.status);

const reloadTable = (): void => {
    router.get(
        subscriptionsIndex.url({
            mergeQuery: { tab: 'subscriptions', status: status.value, search: searchParam() },
        }),
        {},
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            only: ['subscriptions', 'filters', 'statusCounts'],
            reset: ['subscriptions'],
        },
    );
};

/** Reka's `Tabs` gives back `string | number`; only one of the filters is ever picked. */
const selectStatus = (value: string | number): void => {
    const picked = STATUS_FILTERS.find((filter) => filter.value === value);

    if (!filled(picked)) {
        return;
    }

    status.value = picked.value;
    reloadTable();
};

const search = debounce(reloadTable, 300);

/** A range picked on another tab keeps the table's filter and search, which still show when the table opens again. */
const keptQuery = (openTab: SubscriptionsTab): Record<string, string> => {
    const kept: Record<string, string> = { tab: openTab, status: status.value };
    const term = searchParam();

    if (filled(term)) {
        kept.search = term;
    }

    return kept;
};

const statusCount = (value: SubscriptionStatusFilter): string => formatFullNumber(countOrZero(props.statusCounts, value));

watch(searchQuery, () => search());
</script>

<template>
    <Head title="Subscriptions" />

    <AdminLayout
        title="Subscriptions"
        description="Who pays, what they pay for, and who leaves."
    >
        <PageTabs
            :model-value="tab"
            :tabs="TABS"
            test-id-prefix="admin-subscriptions-tab"
            class="flex flex-col gap-6"
            data-testid="admin-subscriptions"
            keeps-tab-in-url
            loads-tab-props
        >
            <template #label="{ tab: value }">{{ TAB_LABELS[value] }}</template>

            <template #default="{ tab: openTab }">
            <div v-if="showsRange(openTab)" class="-mt-2">
                <AnalyticsRangePresets
                    :filters="filters"
                    :bounds="bounds"
                    :url="subscriptionsIndex.url()"
                    :range="range"
                    :presets="ranges"
                    :keep="keptQuery(openTab)"
                />
            </div>

            <TabsContent value="overview">
                <SubscriptionsOverviewTab
                    :overview="overview"
                    :net-mrr="netMrr"
                    :subtitle="rangeSubtitle"
                />
            </TabsContent>

            <TabsContent value="subscriptions" class="flex flex-col gap-4">
                <Tabs :model-value="status" @update:model-value="selectStatus">
                    <TabsList>
                        <TabsTrigger
                            v-for="filter in STATUS_FILTERS"
                            :key="filter.value"
                            :value="filter.value"
                            :data-testid="`admin-subscriptions-filter-${filter.value}`"
                        >
                            {{ filter.label }}
                            <span class="text-xs text-muted-foreground tabular-nums">{{
                                statusCount(filter.value)
                            }}</span>
                        </TabsTrigger>
                    </TabsList>
                </Tabs>
                <SettingsSearch v-model="searchQuery" placeholder="Search by name or email" />
                <SubscriptionsTableTab
                    :subscriptions="subscriptions"
                    :search="filters.search"
                    :status="filters.status"
                />
            </TabsContent>

            <TabsContent value="churn">
                <SubscriptionsChurnTab v-if="filled(churn)" :churn="churn" :subtitle="rangeSubtitle" />
                <div v-else class="flex flex-col gap-6" data-testid="admin-subscriptions-churn-loading">
                    <Skeleton class="h-28 w-full rounded-xl" />
                    <Skeleton class="h-72 w-full rounded-xl" />
                </div>
            </TabsContent>
            </template>
        </PageTabs>
    </AdminLayout>
</template>
