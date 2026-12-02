<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';

import BarListSection from '@/components/admin/shared/BarListSection.vue';
import DailyStackedBarChart from '@/components/admin/shared/DailyStackedBarChart.vue';
import StatGrid from '@/components/admin/shared/StatGrid.vue';
import AnalyticsRangePresets from '@/components/analytics/AnalyticsRangePresets.vue';
import AnalyticsSection from '@/components/analytics/workspace/AnalyticsSection.vue';
import date from '@/date';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { metricChange } from '@/lib/admin/change';
import { countLabel } from '@/lib/admin/format';
import { formatMoneyRounded } from '@/lib/admin/money';
import { formatFullNumber, formatMoney } from '@/lib/utils';
import { index as revenueIndex } from '@/routes/admin/billing/revenue';
import type { AdminRevenue, AdminRevenueBreakdownRow, RevenueKind } from '@/types/admin/billing';
import type { AdminChartSeries, AdminRangeProps, AdminStat, BarListRow } from '@/types/admin/shared';

const KIND_COLORS: Record<RevenueKind, string> = {
    new: 'var(--chart-1)',
    renewal: 'var(--chart-3)',
    plan_change: 'var(--chart-5)',
    other: 'var(--chart-4)',
};

const props = defineProps<AdminRangeProps & { revenue: AdminRevenue }>();

const subtitle = computed((): string => `${date.formatDayMonthYearRange(props.range)} · in US dollars, against the period before`);

const summary = computed((): AdminStat[] => [
    {
        key: 'revenue-net',
        label: 'Net revenue',
        value: formatMoneyRounded(props.revenue.totals.net_cents),
        hint: 'Payments less refunds',
        change: metricChange(props.revenue.changes.net_cents),
    },
    {
        key: 'revenue-gross',
        label: 'Payments',
        value: formatMoneyRounded(props.revenue.totals.gross_cents),
        hint: `${formatFullNumber(props.revenue.totals.payments)} paid invoices`,
        change: metricChange(props.revenue.changes.gross_cents),
    },
    {
        key: 'revenue-new',
        label: 'New subscriptions',
        value: formatFullNumber(props.revenue.totals.new_subscriptions),
        hint: 'First charge of a subscription',
        change: metricChange(props.revenue.changes.new_subscriptions),
    },
    {
        key: 'revenue-refunds',
        label: 'Refunds',
        value: formatMoneyRounded(props.revenue.totals.refunds_cents),
        hint: `Stripe fees ${formatMoneyRounded(props.revenue.totals.fees_cents)}`,
        change: metricChange(props.revenue.changes.refunds_cents, true),
    },
]);

const moneyValue = (_index: number, cents: number): string => formatMoney(cents);

const series = computed((): AdminChartSeries[] => [
    ...props.revenue.kinds.map((kind) => ({
        key: kind.key,
        label: kind.label,
        color: KIND_COLORS[kind.key],
        values: kind.cents_by_day,
        format: moneyValue,
    })),
    {
        key: 'refunds',
        label: 'Refunds',
        color: 'var(--destructive)',
        values: props.revenue.refunds_by_day.map((cents) => -cents),
        format: moneyValue,
    },
]);

const rowsOf = (rows: AdminRevenueBreakdownRow[]): BarListRow[] =>
    rows.map((row) => ({
        key: row.label,
        label: row.label,
        count: row.cents,
        hint: countLabel(row.payments, 'payment', 'payments'),
    }));

const planRows = computed((): BarListRow[] => rowsOf(props.revenue.plans));

const offerRows = computed((): BarListRow[] => rowsOf(props.revenue.offers));

const countryRows = computed((): BarListRow[] => rowsOf(props.revenue.countries));
</script>

<template>
    <Head title="Revenue" />

    <AdminLayout title="Revenue" description="What customers paid each day, and what we refunded.">
        <template #actions>
            <AnalyticsRangePresets
                :filters="filters"
                :bounds="bounds"
                :url="revenueIndex.url()"
                :range="range"
                :presets="ranges"
            />
        </template>

        <div class="flex flex-col gap-6" data-testid="admin-revenue">
            <AnalyticsSection title="Revenue per day" :subtitle="subtitle" flush>
                <StatGrid :stats="summary" />
                <div class="border-t border-border px-4 py-4 sm:px-5">
                    <DailyStackedBarChart
                        :days="revenue.days"
                        :series="series"
                        formats-as-money
                        test-id="admin-revenue-chart"
                    />
                </div>
            </AnalyticsSection>

            <div class="gap-6 lg:columns-2 [&>*]:mb-6 [&>*]:break-inside-avoid">
                <BarListSection title="By plan" subtitle="Payments in the period" :rows="planRows" label-class="w-44" test-id="admin-revenue-plans">
                    <template #value="{ row }">
                        <span class="w-20 shrink-0 text-right text-sm font-medium text-foreground tabular-nums">{{ formatMoneyRounded(row.count) }}</span>
                    </template>
                </BarListSection>
                <BarListSection title="By offer" subtitle="Payments in the period" :rows="offerRows" label-class="w-44" test-id="admin-revenue-offers">
                    <template #value="{ row }">
                        <span class="w-20 shrink-0 text-right text-sm font-medium text-foreground tabular-nums">{{ formatMoneyRounded(row.count) }}</span>
                    </template>
                </BarListSection>
                <BarListSection title="By country" subtitle="From the billing address" :rows="countryRows" label-class="w-44" test-id="admin-revenue-countries">
                    <template #value="{ row }">
                        <span class="w-20 shrink-0 text-right text-sm font-medium text-foreground tabular-nums">{{ formatMoneyRounded(row.count) }}</span>
                    </template>
                </BarListSection>
            </div>
        </div>
    </AdminLayout>
</template>
