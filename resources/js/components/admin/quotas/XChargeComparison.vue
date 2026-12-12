<script setup lang="ts">
import AnalyticsSection from '@/components/analytics/workspace/AnalyticsSection.vue';
import SortableTable from '@/components/SortableTable.vue';
import date from '@/date';
import { filled } from '@/lib/helpers';
import type { AdminXChargeDay } from '@/types/admin/quotas';
import type { SortValue, TableColumn } from '@/types/table';

type Column = 'date' | 'charged' | 'charged_reads' | 'x_debited' | 'difference';

defineProps<{
    days: AdminXChargeDay[];
}>();

const COLUMNS: TableColumn<Column>[] = [
    { key: 'date', label: 'Day (UTC)' },
    { key: 'charged', label: 'Charged to balances', numeric: true },
    { key: 'charged_reads', label: 'Post reads charged', numeric: true },
    { key: 'x_debited', label: 'Post reads X counted', numeric: true },
    { key: 'difference', label: 'Difference', numeric: true },
];

const NOT_READ = '—';

const rowKey = (day: AdminXChargeDay): string => day.date;

const differenceMicros = (day: AdminXChargeDay): number | null => {
    if (filled(day.x_debited_micros)) {
        return day.charged_reads_micros - day.x_debited_micros;
    }

    return null;
};

const sortValue = (day: AdminXChargeDay, column: Column): SortValue => {
    if (column === 'date') {
        return day.date;
    }

    if (column === 'charged') {
        return day.charged_micros;
    }

    if (column === 'charged_reads') {
        return day.charged_reads_micros;
    }

    if (column === 'x_debited') {
        return day.x_debited_micros;
    }

    return differenceMicros(day);
};

const orNotRead = (text: string | null): string => {
    if (filled(text)) {
        return text;
    }

    return NOT_READ;
};
</script>

<template>
    <AnalyticsSection
        title="Charged vs X"
        subtitle="What the wallets were charged for X each UTC day, net of refunds, next to the post reads X counted at its read price"
        flush
    >
        <SortableTable
            :columns="COLUMNS"
            :rows="days"
            :row-key="rowKey"
            :sort-value="sortValue"
            default-sort="date"
            test-id="admin-quota-x-charges"
        >
            <template #cell-date="{ row }">
                <span class="text-sm text-foreground">{{ date.formatDateOnly(row.date) }}</span>
            </template>
            <template #cell-charged="{ row }">
                <span class="text-sm tabular-nums">{{ row.charged }}</span>
            </template>
            <template #cell-charged_reads="{ row }">
                <span class="text-sm tabular-nums">{{ row.charged_reads }}</span>
            </template>
            <template #cell-x_debited="{ row }">
                <span class="text-sm tabular-nums">{{ orNotRead(row.x_debited) }}</span>
            </template>
            <template #cell-difference="{ row }">
                <span class="text-sm tabular-nums">{{ orNotRead(row.difference) }}</span>
            </template>
        </SortableTable>
    </AnalyticsSection>
</template>
