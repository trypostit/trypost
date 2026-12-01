<script setup lang="ts">
import { computed } from 'vue';

import DailyStackedBarChart from '@/components/admin/shared/DailyStackedBarChart.vue';
import AnalyticsSection from '@/components/analytics/workspace/AnalyticsSection.vue';
import { countOrZero } from '@/lib/admin/format';
import { accountColor } from '@/lib/analyticsColors';
import { filled } from '@/lib/helpers';
import type { AdminUsageDay, AdminXUsage } from '@/types/admin/quotas';
import type { AdminChartSeries } from '@/types/admin/shared';

const props = defineProps<{
    usage: AdminXUsage;
}>();

const usageDays = computed((): string[] => props.usage.daily_project_usage.map((day) => day.date));

const hasDailyUsage = computed(() => filled(usageDays.value));

const valuesFor = (entries: AdminUsageDay[]): number[] => {
    const byDate: Record<string, number> = Object.fromEntries(entries.map((entry) => [entry.date, entry.usage]));

    return usageDays.value.map((day) => countOrZero(byDate, day));
};

const appLabel = (clientAppId: string | null, index: number): string => {
    if (filled(clientAppId)) {
        return `App ${clientAppId}`;
    }

    return `App ${index + 1}`;
};

const usageSeries = computed((): AdminChartSeries[] => {
    const apps = props.usage.daily_client_app_usage;

    if (filled(apps)) {
        return apps.map((app, index) => ({
            key: `app_${index}`,
            label: appLabel(app.client_app_id, index),
            color: accountColor(index),
            values: valuesFor(app.usage),
        }));
    }

    return [
        {
            key: 'project',
            label: 'Posts read',
            color: 'var(--chart-3)',
            values: valuesFor(props.usage.daily_project_usage),
        },
    ];
});
</script>

<template>
    <AnalyticsSection
        v-if="hasDailyUsage"
        title="X posts read per day"
        subtitle="Deduplicated per UTC day, as X bills them"
    >
        <DailyStackedBarChart :days="usageDays" :series="usageSeries" test-id="admin-quota-x-daily" />
    </AnalyticsSection>
</template>
