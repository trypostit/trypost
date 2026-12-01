<script setup lang="ts" generic="Row extends Record<string, unknown>">
import { IconChevronDown } from '@tabler/icons-vue';
import { computed, ref } from 'vue';

import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { isNumber, transform } from '@/lib/helpers';
import { formatFullNumber } from '@/lib/utils';
import type { AdminTableColumn } from '@/types/admin/shared';

type SortDirection = 'ascending' | 'descending';

const props = defineProps<{
    columns: AdminTableColumn[];
    rows: Row[];
    rowKey: (row: Row) => string;
    defaultSort: string;
    testId?: string;
}>();

const sortKey = ref(props.defaultSort);
const sortDirection = ref<SortDirection>('descending');

const textOf = (value: unknown): string => transform(value, String, '');

const sorted = computed((): Row[] => {
    const key = sortKey.value;
    const column = props.columns.find((candidate) => candidate.key === key);
    const rows = [...props.rows].sort((left, right) => {
        if (column?.numeric) {
            return (
                transform(left[key], Number, 0) -
                transform(right[key], Number, 0)
            );
        }

        return textOf(left[key]).localeCompare(textOf(right[key]));
    });

    if (sortDirection.value === 'descending') {
        return rows.reverse();
    }

    return rows;
});

/** A new column starts with its largest numbers or its first names. */
const firstDirection = (column: AdminTableColumn): SortDirection => {
    if (column.numeric) {
        return 'descending';
    }

    return 'ascending';
};

const nextDirection = (column: AdminTableColumn): SortDirection => {
    if (sortKey.value !== column.key) {
        return firstDirection(column);
    }

    if (sortDirection.value === 'ascending') {
        return 'descending';
    }

    return 'ascending';
};

const sortOn = (column: AdminTableColumn): void => {
    sortDirection.value = nextDirection(column);
    sortKey.value = column.key;
};

const ariaSort = (key: string): SortDirection | 'none' => {
    if (sortKey.value === key) {
        return sortDirection.value;
    }

    return 'none';
};

const cellText = (column: AdminTableColumn, row: Row): string => {
    const value = row[column.key];

    if (column.numeric && isNumber(value)) {
        return formatFullNumber(value);
    }

    return textOf(value);
};
</script>

<template>
    <div class="min-w-0 overflow-x-auto border-t border-border">
        <Table class="min-w-[720px]" :data-testid="testId">
            <TableHeader>
                <TableRow class="border-border bg-muted/60 hover:bg-muted/60">
                    <TableHead
                        v-for="column in columns"
                        :key="column.key"
                        class="group/column h-10 border-r-0 px-4 py-2 text-xs font-medium text-muted-foreground sm:first:ps-5"
                        :aria-sort="ariaSort(column.key)"
                        :data-testid="`${testId}-header-${column.key}`"
                    >
                        <button
                            type="button"
                            class="group inline-flex cursor-pointer items-center gap-1 rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                            :data-testid="`${testId}-sort-${column.key}`"
                            @click="sortOn(column)"
                        >
                            {{ column.label }}
                            <IconChevronDown
                                class="size-3 transition-opacity group-aria-[sort=ascending]/column:rotate-180 group-aria-[sort=none]/column:opacity-30 group-aria-[sort=none]/column:group-hover:opacity-60"
                                aria-hidden="true"
                            />
                        </button>
                    </TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                <TableRow
                    v-for="(row, index) in sorted"
                    :key="rowKey(row)"
                    class="border-border last:border-b-0"
                    :data-testid="`${testId}-row-${index}`"
                >
                    <TableCell
                        v-for="column in columns"
                        :key="column.key"
                        class="border-r-0 px-4 py-3 not-first:data-[numeric=true]:tabular-nums sm:first:ps-5"
                        :data-numeric="column.numeric"
                        :data-testid="`${testId}-cell-${column.key}`"
                    >
                        <slot :name="`cell-${column.key}`" :row="row">
                            <span class="text-sm font-medium text-foreground">{{
                                cellText(column, row)
                            }}</span>
                        </slot>
                    </TableCell>
                </TableRow>
            </TableBody>
        </Table>
    </div>
</template>
