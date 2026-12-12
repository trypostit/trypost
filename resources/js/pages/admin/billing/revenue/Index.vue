<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { computed } from 'vue';

import BarListSection from '@/components/admin/shared/BarListSection.vue';
import DailyStackedBarChart from '@/components/admin/shared/DailyStackedBarChart.vue';
import EmptyMessage from '@/components/admin/shared/EmptyMessage.vue';
import StatGrid from '@/components/admin/shared/StatGrid.vue';
import AnalyticsRangePresets from '@/components/analytics/AnalyticsRangePresets.vue';
import AnalyticsSection from '@/components/analytics/workspace/AnalyticsSection.vue';
import SortableTable from '@/components/SortableTable.vue';
import date from '@/date';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { metricChange } from '@/lib/admin/change';
import { countryFlag, countryName } from '@/lib/admin/countries';
import { countLabel, percentOf } from '@/lib/admin/format';
import { formatMoneyRounded } from '@/lib/admin/money';
import { filled, transform } from '@/lib/helpers';
import { formatFullNumber, formatMoney, formatPercent } from '@/lib/utils';
import { index as revenueIndex } from '@/routes/admin/billing/revenue';
import type { AdminRevenue, AdminRevenueBreakdownRow, RevenueKind } from '@/types/admin/billing';
import type { AdminChartSeries, AdminRangeProps, AdminStat, BarListRow } from '@/types/admin/shared';
import type { TableColumn } from '@/types/table';

const KIND_COLORS: Record<RevenueKind, string> = {
    new: 'var(--chart-1)',
    renewal: 'var(--chart-3)',
    plan_change: 'var(--chart-5)',
    wallet: 'var(--chart-2)',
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

type CountryColumn = 'country' | 'payments' | 'cents' | 'share';

interface CountryRow {
    key: string;
    flag: string;
    country: string;
    payments: number;
    cents: number;
    share: number;
}

const COUNTRY_COLUMNS: TableColumn<CountryColumn>[] = [
    { key: 'country', label: 'Country' },
    { key: 'payments', label: 'Payments', numeric: true },
    { key: 'cents', label: 'Revenue', numeric: true },
    { key: 'share', label: 'Share', numeric: true },
];

const rowsOf = (rows: AdminRevenueBreakdownRow[]): BarListRow[] =>
    rows.map((row) => ({
        key: row.label,
        label: row.label,
        count: row.cents,
        hint: countLabel(row.payments, 'payment', 'payments'),
    }));

const breakdowns = computed((): { key: string; title: string; rows: BarListRow[] }[] => [
    { key: 'plans', title: 'By plan', rows: rowsOf(props.revenue.plans) },
    { key: 'offers', title: 'By offer', rows: rowsOf(props.revenue.offers) },
]);

const countryRows = computed((): CountryRow[] =>
    props.revenue.countries.map((row) => ({
        key: transform(row.code, String, 'unknown'),
        flag: countryFlag(row.code),
        country: countryName(row.code),
        payments: row.payments,
        cents: row.cents,
        share: percentOf(row.cents, props.revenue.totals.gross_cents),
    })),
);

const hasCountries = computed((): boolean => filled(countryRows.value));

const countryKey = (row: CountryRow): string => row.key;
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

            <div class="grid gap-6 lg:grid-cols-2">
                <BarListSection
                    v-for="breakdown in breakdowns"
                    :key="breakdown.key"
                    :title="breakdown.title"
                    subtitle="Payments in the period"
                    :rows="breakdown.rows"
                    label-class="w-44"
                    :test-id="`admin-revenue-${breakdown.key}`"
                >
                    <template #value="{ row }">
                        <span class="w-20 shrink-0 text-right text-sm font-medium text-foreground tabular-nums">{{ formatMoneyRounded(row.count) }}</span>
                    </template>
                </BarListSection>
            </div>

            <AnalyticsSection title="By country" subtitle="Payments in the period, from the billing address" flush>
                <EmptyMessage v-if="!hasCountries" variant="section">Nothing in this period.</EmptyMessage>
                <SortableTable
                    v-else
                    :columns="COUNTRY_COLUMNS"
                    :rows="countryRows"
                    :row-key="countryKey"
                    default-sort="cents"
                    test-id="admin-revenue-countries"
                >
                    <template #cell-country="{ row }">
                        <span class="flex items-center gap-2 text-sm font-medium text-foreground">
                            <span v-if="filled(row.flag)" aria-hidden="true">{{ row.flag }}</span>
                            {{ row.country }}
                        </span>
                    </template>
                    <template #cell-cents="{ row }">
                        <span class="text-sm font-medium text-foreground">{{ formatMoneyRounded(row.cents) }}</span>
                    </template>
                    <template #cell-share="{ row }">
                        <span class="text-sm text-muted-foreground">{{ formatPercent(row.share, 1) }}</span>
                    </template>
                </SortableTable>
            </AnalyticsSection>
        </div>
    </AdminLayout>
</template>
