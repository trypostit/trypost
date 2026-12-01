<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';

import QuotaBar from '@/components/admin/quotas/QuotaBar.vue';
import XCostEstimate from '@/components/admin/quotas/XCostEstimate.vue';
import XCredits from '@/components/admin/quotas/XCredits.vue';
import XDailyUsage from '@/components/admin/quotas/XDailyUsage.vue';
import XProjectUsage from '@/components/admin/quotas/XProjectUsage.vue';
import AdminEmptyState from '@/components/admin/shared/AdminEmptyState.vue';
import AnalyticsRangePresets from '@/components/analytics/AnalyticsRangePresets.vue';
import AnalyticsSection from '@/components/analytics/workspace/AnalyticsSection.vue';
import PageTabs from '@/components/PageTabs.vue';
import PlatformBrandIcon from '@/components/PlatformBrandIcon.vue';
import { TabsContent } from '@/components/ui/tabs';
import { getPlatformLabel } from '@/composables/usePlatformLogo';
import date from '@/date';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { filled } from '@/lib/helpers';
import { index as quotasIndex } from '@/routes/admin/quotas';
import type { AdminQuotaUsage, QuotaSource } from '@/types/admin/quotas';
import type { AnalyticsFilters, AnalyticsRangePreset, DateRange } from '@/types/analytics';

const YOUTUBE_ENV_LINES = [
    'YOUTUBE_QUOTA_MONITORING_ENABLED=true',
    'YOUTUBE_QUOTA_GCP_PROJECT_ID=',
    'YOUTUBE_QUOTA_GCP_CREDENTIALS=',
];

const X_ENV_LINES = ['X_USAGE_MONITORING_ENABLED=true', 'X_BEARER_TOKEN='];

const QUOTA_TABS: QuotaSource[] = ['x', 'youtube'];

const X_TAB_QUERY = { tab: 'x' };

const props = defineProps<{
    tab: string;
    quotas: AdminQuotaUsage;
    range: DateRange;
    bounds: { min: string | null; max: string | null };
    ranges: Exclude<AnalyticsRangePreset, 'custom'>[];
    filters: AnalyticsFilters;
}>();

const updatedLabel = (takenAt: string | null): string => {
    if (filled(takenAt)) {
        return `Updated ${date.diffForHumans(takenAt)}`;
    }

    return 'Not read yet: it runs every 6 hours';
};

const hasYouTubeQuotas = computed(() => filled(props.quotas.youtube.quotas));

const youtubeSubtitle = computed((): string => {
    const updated = updatedLabel(props.quotas.youtube.taken_at);

    if (filled(props.quotas.youtube.since)) {
        return `${updated} · Today since ${date.formatDateTime(props.quotas.youtube.since)}`;
    }

    return updated;
});

const xSubtitle = computed((): string => updatedLabel(props.quotas.x.taken_at));

const hasEstimate = computed(() => filled(props.quotas.x.estimate));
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
            >
                <template #label="{ tab: value }">
                    <PlatformBrandIcon :platform="value" colored class="size-4" />
                    {{ getPlatformLabel(value) }}
                </template>

                <TabsContent value="youtube" class="flex flex-col gap-6">
                    <AnalyticsSection
                        title="YouTube API"
                        :subtitle="youtubeSubtitle"
                        flush
                    >
                        <div
                            v-if="!quotas.youtube.configured"
                            class="border-t border-border px-4 py-5 sm:px-5"
                            data-testid="admin-quota-youtube-off"
                        >
                            <p class="text-sm text-muted-foreground">
                                Reads the project quota from Google Cloud Monitoring.
                                Create a service account with only the Monitoring Viewer
                                role in the project of the YouTube app, then set:
                            </p>
                            <pre
                                class="mt-3 overflow-x-auto rounded-lg bg-muted px-3 py-2 text-xs text-foreground"
                            ><code v-for="line in YOUTUBE_ENV_LINES" :key="line" class="block">{{ line }}</code></pre>
                        </div>
                        <div
                            v-else
                            class="flex flex-col gap-5 border-t border-border px-4 py-5 sm:px-5"
                            data-testid="admin-quota-youtube"
                        >
                            <AdminEmptyState v-if="!hasYouTubeQuotas" variant="inset">
                                No usage reported by Google yet.
                            </AdminEmptyState>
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
                        <div
                            v-if="!quotas.x.configured"
                            class="border-t border-border px-4 py-5 sm:px-5"
                            data-testid="admin-quota-x-off"
                        >
                            <p class="text-sm text-muted-foreground">
                                Reads the credit balance and the post usage with the
                                app's bearer token, from the X developer console. Set:
                            </p>
                            <pre
                                class="mt-3 overflow-x-auto rounded-lg bg-muted px-3 py-2 text-xs text-foreground"
                            ><code v-for="line in X_ENV_LINES" :key="line" class="block">{{ line }}</code></pre>
                        </div>
                        <template v-else>
                            <XCredits v-if="filled(quotas.x.credits)" :credits="quotas.x.credits" />
                            <XProjectUsage v-if="filled(quotas.x.usage)" :usage="quotas.x.usage" />
                        </template>
                    </AnalyticsSection>

                    <XCostEstimate v-if="hasEstimate" :estimate="quotas.x.estimate" :prices="quotas.x.prices" />

                    <template v-if="quotas.x.configured">
                        <XDailyUsage v-if="filled(quotas.x.usage)" :usage="quotas.x.usage" />
                    </template>
                </TabsContent>
            </PageTabs>
        </div>
    </AdminLayout>
</template>
