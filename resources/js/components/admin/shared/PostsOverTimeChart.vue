<script setup lang="ts">
import { computed } from 'vue';

import DailyStackedBarChart from '@/components/admin/shared/DailyStackedBarChart.vue';
import { bucketRangeLabel } from '@/lib/bucketLabels';
import type { AdminPublishingChart } from '@/types/admin/posts';
import type { AdminChartSeries } from '@/types/admin/shared';

const props = defineProps<{
    chart: AdminPublishingChart;
}>();

const starts = computed(() => props.chart.periods.map((period) => period.start));

const tooltipLabels = computed((): string[] =>
    props.chart.periods.map((period) => bucketRangeLabel(period, props.chart.resolution)),
);

const series = computed((): AdminChartSeries[] => [
    {
        key: 'published',
        label: 'Published',
        color: 'var(--chart-3)',
        values: props.chart.periods.map((period) => period.published),
    },
    {
        key: 'failed',
        label: 'Failed',
        color: 'var(--destructive)',
        values: props.chart.periods.map((period) => period.failed),
    },
]);
</script>

<template>
    <DailyStackedBarChart
        :days="starts"
        :tooltip-labels="tooltipLabels"
        :series="series"
        test-id="admin-publishing-chart"
    />
</template>
