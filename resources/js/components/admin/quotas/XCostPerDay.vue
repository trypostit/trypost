<script setup lang="ts">
import { computed } from 'vue';

import DailyStackedBarChart from '@/components/admin/shared/DailyStackedBarChart.vue';
import StatGrid from '@/components/admin/shared/StatGrid.vue';
import AnalyticsSection from '@/components/analytics/workspace/AnalyticsSection.vue';
import { blank, filled } from '@/lib/helpers';
import { currencyFromCents, currencyFromMicros, microsToCents } from '@/lib/money';
import { formatFullNumber } from '@/lib/utils';
import type { AdminXCostDay, AdminXPrices } from '@/types/admin/quotas';
import type { AdminChartSeries, AdminStat } from '@/types/admin/shared';

const props = defineProps<{
    estimate: AdminXCostDay[];
    prices: AdminXPrices;
}>();

const estimateDays = computed((): string[] => props.estimate.map((day) => day.date));

const costLine = (pickCount: (day: AdminXCostDay) => number) => (index: number, cents: number): string => {
    const day = props.estimate[index];

    if (filled(day)) {
        return `${formatFullNumber(pickCount(day))} posts · ${currencyFromCents(cents)}`;
    }

    return currencyFromCents(cents);
};

const costSeries = computed((): AdminChartSeries[] => [
    {
        key: 'cost_reads',
        label: `Posts read (${currencyFromMicros(props.prices.read_micros)} each)`,
        color: 'var(--chart-1)',
        values: props.estimate.map((day) => microsToCents(day.cost_reads_micros)),
        format: costLine((day) => day.reads),
    },
    {
        key: 'cost_plain',
        label: `Posts without a link (${currencyFromMicros(props.prices.plain_micros)} each)`,
        color: 'var(--chart-3)',
        values: props.estimate.map((day) => microsToCents(day.cost_plain_micros)),
        format: costLine((day) => day.plain),
    },
    {
        key: 'cost_with_link',
        label: `Posts with a link (${currencyFromMicros(props.prices.with_link_micros)} each)`,
        color: 'var(--chart-5)',
        values: props.estimate.map((day) => microsToCents(day.cost_with_link_micros)),
        format: costLine((day) => day.with_link),
    },
]);

const dayCost = (day: AdminXCostDay): number => day.cost_reads_micros + day.cost_plain_micros + day.cost_with_link_micros;

const sumOf = (pick: (day: AdminXCostDay) => number): number =>
    props.estimate.reduce((total, day) => total + pick(day), 0);

const averagePerDay = (total: number): number => {
    if (blank(props.estimate)) {
        return 0;
    }

    return total / props.estimate.length;
};

const estimateStats = computed((): AdminStat[] => {
    const total = sumOf(dayCost);

    return [
        { key: 'x-estimate-total', label: `Estimated, last ${props.estimate.length} days`, value: currencyFromMicros(total) },
        { key: 'x-estimate-daily', label: 'Estimated per day', value: currencyFromMicros(averagePerDay(total)) },
        { key: 'x-estimate-reads', label: 'From reads', value: currencyFromMicros(sumOf((day) => day.cost_reads_micros)) },
        { key: 'x-estimate-links', label: 'From posts with a link', value: currencyFromMicros(sumOf((day) => day.cost_with_link_micros)) },
    ];
});
</script>

<template>
    <AnalyticsSection
        title="Estimated cost per day"
        subtitle="An estimate from X's public prices, not what X billed: the X developer console has that"
        flush
    >
        <StatGrid :stats="estimateStats" />
        <div class="border-t border-border px-4 py-4 sm:px-5">
            <DailyStackedBarChart
                :days="estimateDays"
                :series="costSeries"
                formats-as-money
                test-id="admin-quota-x-cost"
            />
        </div>
    </AnalyticsSection>
</template>
