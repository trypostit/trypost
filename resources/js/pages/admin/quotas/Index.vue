<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';

import QuotaBar from '@/components/admin/quotas/QuotaBar.vue';
import QuotaSetupHint from '@/components/admin/quotas/QuotaSetupHint.vue';
import XChargeComparison from '@/components/admin/quotas/XChargeComparison.vue';
import XCostPerDay from '@/components/admin/quotas/XCostPerDay.vue';
import XCreditBalance from '@/components/admin/quotas/XCreditBalance.vue';
import XReadsPerDay from '@/components/admin/quotas/XReadsPerDay.vue';
import XUsageCap from '@/components/admin/quotas/XUsageCap.vue';
import EmptyMessage from '@/components/admin/shared/EmptyMessage.vue';
import AnalyticsRangePresets from '@/components/analytics/AnalyticsRangePresets.vue';
import AnalyticsSection from '@/components/analytics/workspace/AnalyticsSection.vue';
import PageTabs from '@/components/PageTabs.vue';
import PlatformLogo from '@/components/PlatformLogo.vue';
import { Skeleton } from '@/components/ui/skeleton';
import { TabsContent } from '@/components/ui/tabs';
import { getPlatformLabel } from '@/composables/usePlatformLogo';
import date from '@/date';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { filled } from '@/lib/helpers';
import { index as quotasIndex } from '@/routes/admin/quotas';
import type {
    AdminQuotaUsage,
    AdminXChargeDay,
    QuotaSource,
} from '@/types/admin/quotas';
import type { AdminRangeProps } from '@/types/admin/shared';

const YOUTUBE_ENV_LINES = [
    'YOUTUBE_QUOTA_MONITORING_ENABLED=true',
    'YOUTUBE_QUOTA_GCP_PROJECT_ID=',
    'YOUTUBE_QUOTA_GCP_CREDENTIALS=',
];

const X_ENV_LINES = ['X_USAGE_MONITORING_ENABLED=true', 'X_BEARER_TOKEN='];

const QUOTA_TABS: QuotaSource[] = ['x', 'youtube'];

const X_TAB_QUERY = { tab: 'x' };

const props = defineProps<
    AdminRangeProps & {
        tab: string;
        quotas: AdminQuotaUsage;
        comparesCharges: boolean;
        x?: AdminXChargeDay[];
    }
>();

const updatedLabel = (takenAt: string | null, cadence: string): string => {
    if (filled(takenAt)) {
        return `Updated ${date.diffForHumans(takenAt)}`;
    }

    return `Not read yet: it runs ${cadence}`;
};

const hasYouTubeQuotas = computed(() => filled(props.quotas.youtube.quotas));

const youtubeSubtitle = computed((): string => {
    const updated = updatedLabel(props.quotas.youtube.taken_at, 'every hour');

    if (filled(props.quotas.youtube.since)) {
        return `${updated} · Today since ${date.formatDateTime(props.quotas.youtube.since)}`;
    }

    return updated;
});

const xSubtitle = computed((): string =>
    updatedLabel(props.quotas.x.taken_at, 'every 6 hours'),
);

const hasEstimate = computed(() => filled(props.quotas.x.estimate));

const isLoadingCharges = computed(() => props.x === undefined);

const chargeDays = computed((): AdminXChargeDay[] => {
    if (filled(props.x)) {
        return props.x;
    }

    return [];
});
</script>

<template>
    <Head title="Quotas" />

    <AdminLayout
        title="Quotas and spend"
        description="What each network reports, read four times a day, so you can ask for more before it runs out."
    >
        <div class="flex flex-col gap-6" data-testid="admin-quotas">
            <PageTabs
                :model-value="tab"
                :tabs="QUOTA_TABS"
                test-id-prefix="admin-quota-tab"
                class="flex flex-col gap-6"
                keeps-tab-in-url
                loads-tab-props
            >
                <template #label="{ tab: value }">
                    <PlatformLogo :title="null" :platform="value" :size="16" />
                    {{ getPlatformLabel(value) }}
                </template>

                <TabsContent value="youtube" class="flex flex-col gap-6">
                    <AnalyticsSection
                        title="YouTube API"
                        :subtitle="youtubeSubtitle"
                        flush
                    >
                        <QuotaSetupHint
                            v-if="!quotas.youtube.configured"
                            :env-lines="YOUTUBE_ENV_LINES"
                            test-id="admin-quota-youtube-off"
                        >
                            Reads the project quota from Google Cloud
                            Monitoring. Create a service account with only the
                            Monitoring Viewer role in the project of the YouTube
                            app, then set:
                        </QuotaSetupHint>
                        <div
                            v-else
                            class="flex flex-col gap-5 border-t border-border px-4 py-5 sm:px-5"
                            data-testid="admin-quota-youtube"
                        >
                            <EmptyMessage
                                v-if="!hasYouTubeQuotas"
                                variant="inset"
                            >
                                No usage reported by Google yet.
                            </EmptyMessage>
                            <QuotaBar
                                v-for="quota in quotas.youtube.quotas"
                                :key="quota.key"
                                :label="quota.label"
                                :used="quota.usage"
                                :limit="quota.daily_limit"
                                :test-id="`admin-quota-youtube-${quota.key}`"
                            />
                        </div>
                    </AnalyticsSection>
                </TabsContent>

                <TabsContent value="x" class="flex flex-col gap-6">
                    <div
                        class="flex min-w-0 flex-wrap items-center justify-between gap-2"
                        data-testid="admin-quota-x-toolbar"
                    >
                        <AnalyticsRangePresets
                            :filters="filters"
                            :bounds="bounds"
                            :url="quotasIndex.url()"
                            :range="range"
                            :keep="X_TAB_QUERY"
                            :presets="ranges"
                            :custom="false"
                        />
                        <span class="text-xs text-muted-foreground"
                            >UTC days · X keeps the last 90 days</span
                        >
                    </div>

                    <AnalyticsSection title="X API" :subtitle="xSubtitle" flush>
                        <QuotaSetupHint
                            v-if="!quotas.x.configured"
                            :env-lines="X_ENV_LINES"
                            test-id="admin-quota-x-off"
                        >
                            Reads the credit balance and the post usage with the
                            app's bearer token, from the X developer console.
                            Set:
                        </QuotaSetupHint>
                        <template v-else>
                            <XCreditBalance
                                v-if="filled(quotas.x.credits)"
                                :credits="quotas.x.credits"
                            />
                            <XUsageCap
                                v-if="filled(quotas.x.usage)"
                                :usage="quotas.x.usage"
                            />
                        </template>
                    </AnalyticsSection>

                    <XCostPerDay
                        v-if="hasEstimate"
                        :estimate="quotas.x.estimate"
                        :prices="quotas.x.prices"
                    />

                    <template v-if="comparesCharges">
                        <Skeleton
                            v-if="isLoadingCharges"
                            class="h-48 w-full rounded-xl"
                            aria-busy="true"
                            data-testid="admin-quota-x-charges-loading"
                        />
                        <XChargeComparison v-else :days="chargeDays" />
                    </template>

                    <template v-if="quotas.x.configured">
                        <XReadsPerDay
                            v-if="filled(quotas.x.usage)"
                            :usage="quotas.x.usage"
                        />
                    </template>
                </TabsContent>
            </PageTabs>
        </div>
    </AdminLayout>
</template>
