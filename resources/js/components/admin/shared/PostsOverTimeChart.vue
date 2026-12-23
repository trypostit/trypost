<script setup lang="ts">
import { computed } from 'vue';

import DailyStackedBarChart from '@/components/admin/shared/DailyStackedBarChart.vue';
import { axisBucketLabel, bucketRangeLabel } from '@/lib/bucketLabels';
import type { AdminPublishingChart } from '@/types/admin/posts';
import type { AdminChartLabel, AdminChartSeries } from '@/types/admin/shared';

const props = defineProps<{
    chart: AdminPublishingChart;
}>();

const starts = computed(() => props.chart.periods.map((period) => period.start));

const labels = computed((): AdminChartLabel[] =>
    props.chart.periods.map((period) => ({
        axis: axisBucketLabel(period, props.chart.resolution),
        tooltip: bucketRangeLabel(period, props.chart.resolution),
    })),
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
        :labels="labels"
        :series="series"
        test-id="admin-publishing-chart"
    />
</template>
