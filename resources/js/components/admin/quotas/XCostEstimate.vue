<script setup lang="ts">
import { computed } from 'vue';

import AdminDailyBarChart from '@/components/admin/shared/AdminDailyBarChart.vue';
import AdminStatGrid from '@/components/admin/shared/AdminStatGrid.vue';
import AnalyticsSection from '@/components/analytics/workspace/AnalyticsSection.vue';
import { dollarsToCents, formatDollars } from '@/lib/admin/money';
import { blank, filled } from '@/lib/helpers';
import { formatFullNumber, formatMoney } from '@/lib/utils';
import type { AdminXCostDay, AdminXPrices } from '@/types/admin/quotas';
import type { AdminChartSeries, AdminStat } from '@/types/admin/shared';

const props = defineProps<{
    estimate: AdminXCostDay[];
    prices: AdminXPrices;
}>();

const estimateDays = computed((): string[] => props.estimate.map((day) => day.date));

const unitPrice = (dollars: number): string => formatDollars(dollars, 3);

const costLine = (pickCount: (day: AdminXCostDay) => number) => (index: number, cents: number): string => {
    const day = props.estimate[index];

    if (filled(day)) {
        return `${formatFullNumber(pickCount(day))} posts · ${formatMoney(cents)}`;
    }

    return formatMoney(cents);
};

const costSeries = computed((): AdminChartSeries[] => [
    {
        key: 'cost_reads',
        label: `Posts read (${unitPrice(props.prices.read)} each)`,
        color: 'var(--chart-1)',
        values: props.estimate.map((day) => dollarsToCents(day.cost_reads)),
        format: costLine((day) => day.reads),
    },
    {
        key: 'cost_plain',
        label: `Posts without a link (${unitPrice(props.prices.plain)} each)`,
        color: 'var(--chart-3)',
        values: props.estimate.map((day) => dollarsToCents(day.cost_plain)),
        format: costLine((day) => day.plain),
    },
    {
        key: 'cost_with_link',
        label: `Posts with a link (${unitPrice(props.prices.with_link)} each)`,
        color: 'var(--chart-5)',
        values: props.estimate.map((day) => dollarsToCents(day.cost_with_link)),
        format: costLine((day) => day.with_link),
    },
]);

const dayCost = (day: AdminXCostDay): number => day.cost_reads + day.cost_plain + day.cost_with_link;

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
        { key: 'x-estimate-total', label: `Estimated, last ${props.estimate.length} days`, value: formatDollars(total) },
        { key: 'x-estimate-daily', label: 'Estimated per day', value: formatDollars(averagePerDay(total)) },
        { key: 'x-estimate-reads', label: 'From reads', value: formatDollars(sumOf((day) => day.cost_reads)) },
        { key: 'x-estimate-links', label: 'From posts with a link', value: formatDollars(sumOf((day) => day.cost_with_link)) },
    ];
});
</script>

<template>
    <AnalyticsSection
        title="Estimated cost per day"
        subtitle="An estimate from X's public prices, not what X billed: the X developer console has that"
        flush
    >
        <AdminStatGrid :stats="estimateStats" />
        <div class="border-t border-border px-4 py-4 sm:px-5">
            <AdminDailyBarChart
                :days="estimateDays"
                :series="costSeries"
                formats-as-money
                test-id="admin-quota-x-cost"
            />
        </div>
    </AnalyticsSection>
</template>
