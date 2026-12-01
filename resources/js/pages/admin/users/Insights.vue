<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';

import ChurnRiskTab from '@/components/admin/users/insights/ChurnRiskTab.vue';
import TopAccountsTab from '@/components/admin/users/insights/TopAccountsTab.vue';
import UsageOverviewTab from '@/components/admin/users/insights/UsageOverviewTab.vue';
import AnalyticsRangePresets from '@/components/analytics/AnalyticsRangePresets.vue';
import PageTabs from '@/components/PageTabs.vue';
import { Skeleton } from '@/components/ui/skeleton';
import { TabsContent } from '@/components/ui/tabs';
import date from '@/date';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { filled } from '@/lib/helpers';
import { index as insightsIndex } from '@/routes/admin/users/insights';
import type { AdminRangeProps } from '@/types/admin/shared';
import type { AdminChurnRisk, AdminTopAccount, AdminUsageOverview, UserInsightsTab } from '@/types/admin/userInsights';

const TABS: UserInsightsTab[] = ['overview', 'top', 'churn'];

const TAB_LABELS: Record<UserInsightsTab, string> = {
    overview: 'Overview',
    top: 'Top accounts',
    churn: 'Churn risk',
};

const props = defineProps<AdminRangeProps & {
    tab: string;
    overview: AdminUsageOverview;
    top?: AdminTopAccount[];
    churn?: AdminChurnRisk;
}>();

const rangeLabel = computed((): string => date.formatDayMonthYearRange(props.range));

const overviewSubtitle = computed((): string => `${rangeLabel.value} · against the period before`);

const keptQuery = (openTab: UserInsightsTab): Record<string, string> => ({ tab: openTab });
</script>

<template>
    <Head title="People insights" />

    <AdminLayout title="Insights" description="How the accounts use TryPost, and which may leave.">
        <PageTabs
            :model-value="tab"
            :tabs="TABS"
            test-id-prefix="admin-user-insights-tab"
            class="flex flex-col gap-6"
            data-testid="admin-user-insights"
            keeps-tab-in-url
            loads-tab-props
        >
            <template #label="{ tab: value }">{{ TAB_LABELS[value] }}</template>

            <template #default="{ tab: openTab }">
                <div class="-mt-2">
                    <AnalyticsRangePresets
                        :filters="filters"
                        :bounds="bounds"
                        :url="insightsIndex.url()"
                        :range="range"
                        :presets="ranges"
                        :keep="keptQuery(openTab)"
                    />
                </div>

                <TabsContent value="overview">
                    <UsageOverviewTab :overview="overview" :subtitle="overviewSubtitle" />
                </TabsContent>

                <TabsContent value="top">
                    <TopAccountsTab :accounts="top" :subtitle="rangeLabel" />
                </TabsContent>

                <TabsContent value="churn">
                    <ChurnRiskTab v-if="filled(churn)" :churn="churn" />
                    <div v-else class="flex flex-col gap-6" data-testid="admin-user-insights-churn-loading">
                        <Skeleton class="h-28 w-full rounded-xl" />
                        <Skeleton class="h-72 w-full rounded-xl" />
                    </div>
                </TabsContent>
            </template>
        </PageTabs>
    </AdminLayout>
</template>
