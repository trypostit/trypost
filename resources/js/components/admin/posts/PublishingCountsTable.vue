<script setup lang="ts" generic="Row extends AdminPublishOutcomes, Key extends string">
import { computed } from 'vue';

import SortableTable from '@/components/SortableTable.vue';
import { PUBLISHING_COUNT_COLUMNS } from '@/lib/admin/publishing';
import { formatFullNumber, formatPercent } from '@/lib/utils';
import type { AdminPublishOutcomes } from '@/types/admin/posts';
import type { TableColumn } from '@/types/table';

const props = defineProps<{
    /** The column that names each row, before the counts; its cell is the `name` slot. */
    nameColumn: TableColumn<Key>;
    rows: Row[];
    rowKey: (row: Row) => string;
    alarmingFailureRate: number;
    testId: string;
}>();

defineSlots<{
    name(props: { row: Row }): unknown;
}>();

const columns = computed((): TableColumn<string>[] => [props.nameColumn, ...PUBLISHING_COUNT_COLUMNS]);

const rateClass = (rate: number): string => {
    if (rate >= props.alarmingFailureRate) {
        return 'text-destructive';
    }

    return 'text-foreground';
};
</script>

<template>
    <SortableTable
        :columns="columns"
        :rows="rows"
        :row-key="rowKey"
        default-sort="published"
        :test-id="testId"
    >
        <template #[`cell-${nameColumn.key}`]="{ row }">
            <slot name="name" :row="row" />
        </template>
        <template #cell-published="{ row }">
            <span class="text-sm font-medium text-foreground">{{ formatFullNumber(row.published) }}</span>
        </template>
        <template #cell-failed="{ row }">
            <span class="text-sm font-medium text-foreground">{{ formatFullNumber(row.failed) }}</span>
        </template>
        <template #cell-failure_rate="{ row }">
            <span class="text-sm font-medium" :class="rateClass(row.failure_rate)">{{
                formatPercent(row.failure_rate, 1)
            }}</span>
        </template>
    </SortableTable>
</template>
