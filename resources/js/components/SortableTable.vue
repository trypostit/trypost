<script setup lang="ts" generic="Row extends object, Key extends string">
import { IconChevronDown } from '@tabler/icons-vue';
import { computed, ref, watch } from 'vue';

import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import { blank, filled, isNumber, transform } from '@/lib/helpers';
import { formatFullNumber } from '@/lib/utils';
import type { SortValue, TableColumn } from '@/types/table';

type SortDirection = 'ascending' | 'descending';

const props = defineProps<{
    /** The columns to show, in order; the first one heads each row. They may change (a column picker). */
    columns: TableColumn<Key>[];
    rows: Row[];
    rowKey: (row: Row) => string;
    defaultSort: Key;
    /** How a column of a row sorts; without it, the row's field named like the column. */
    sortValue?: (row: Row, key: Key) => SortValue;
    testId: string;
    /** Rows per page; without it every row shows. */
    pageSize?: number;
    /** Leaves out the top border, for a table that opens its own card. */
    flush?: boolean;
}>();

const scrollClass = computed((): string => {
    if (props.flush) {
        return 'overflow-x-auto';
    }

    return 'overflow-x-auto border-t border-border';
});

const fieldValue = (row: Row, key: Key): SortValue => {
    const value: unknown = Reflect.get(row, key);

    if (isNumber(value)) {
        return value;
    }

    return transform(value, String);
};

const valueOf = (row: Row, key: Key): SortValue => {
    if (filled(props.sortValue)) {
        return props.sortValue(row, key);
    }

    return fieldValue(row, key);
};

/** A new column starts with its largest numbers, its newest days or its first names. */
const firstDirection = (column: TableColumn<Key>): SortDirection => {
    if (column.numeric) {
        return 'descending';
    }

    if (column.newestFirst) {
        return 'descending';
    }

    return 'ascending';
};

const columnFor = (key: Key): TableColumn<Key> | undefined => props.columns.find((column) => column.key === key);

const chosenKey = ref(props.defaultSort);
const sortDirection = ref<SortDirection>(transform(columnFor(props.defaultSort), firstDirection, 'descending'));

/** The chosen column, or the default one when the chosen one left the table. */
const sortKey = computed((): Key => {
    if (filled(columnFor(chosenKey.value))) {
        return chosenKey.value;
    }

    if (filled(columnFor(props.defaultSort))) {
        return props.defaultSort;
    }

    return props.columns[0].key;
});

const compareValues = (left: SortValue, right: SortValue): number => {
    if (isNumber(left) && isNumber(right)) {
        return left - right;
    }

    return String(left).localeCompare(String(right));
};

/** Rows without a value always come last, whatever the direction. */
const compareRows = (left: Row, right: Row): number => {
    const leftValue = valueOf(left, sortKey.value);
    const rightValue = valueOf(right, sortKey.value);

    if (blank(leftValue) && blank(rightValue)) {
        return props.rowKey(left).localeCompare(props.rowKey(right));
    }

    if (blank(leftValue)) {
        return 1;
    }

    if (blank(rightValue)) {
        return -1;
    }

    const byValue = compareValues(leftValue, rightValue);

    if (byValue === 0) {
        return props.rowKey(left).localeCompare(props.rowKey(right));
    }

    if (sortDirection.value === 'descending') {
        return -byValue;
    }

    return byValue;
};

const sorted = computed((): Row[] => [...props.rows].sort(compareRows));

const page = ref(1);

const rowsPerPage = computed((): number => {
    if (filled(props.pageSize)) {
        return props.pageSize;
    }

    return Math.max(1, props.rows.length);
});

const lastPage = computed((): number => Math.max(1, Math.ceil(props.rows.length / rowsPerPage.value)));

const visibleRows = computed((): Row[] => sorted.value.slice((page.value - 1) * rowsPerPage.value, page.value * rowsPerPage.value));

const goToPage = (target: number): void => {
    page.value = target;
};

const rowHeader = computed((): TableColumn<Key> => props.columns[0]);
const otherColumns = computed((): TableColumn<Key>[] => props.columns.slice(1));

const nextDirection = (column: TableColumn<Key>): SortDirection => {
    if (sortKey.value !== column.key) {
        return firstDirection(column);
    }

    if (sortDirection.value === 'ascending') {
        return 'descending';
    }

    return 'ascending';
};

const sortOn = (column: TableColumn<Key>): void => {
    sortDirection.value = nextDirection(column);
    chosenKey.value = column.key;
};

const rowSet = computed((): string => props.rows.map(props.rowKey).sort().join());

watch([rowSet, sortKey, sortDirection], () => goToPage(1));

const ariaSort = (key: Key): SortDirection | 'none' => {
    if (sortKey.value === key) {
        return sortDirection.value;
    }

    return 'none';
};

const cellText = (column: TableColumn<Key>, row: Row): string => {
    const value = valueOf(row, column.key);

    if (column.numeric && isNumber(value)) {
        return formatFullNumber(value);
    }

    return transform(value, String, '');
};
</script>

<template>
    <div class="min-w-0">
        <div :class="scrollClass">
            <Table class="min-w-[720px]" :data-testid="testId">
                <TableHeader>
                    <TableRow class="border-border bg-muted/60 hover:bg-muted/60">
                        <TableHead
                            v-for="column in columns"
                            :key="column.key"
                            class="group/column h-10 border-r-0 px-4 py-2 text-xs font-medium whitespace-nowrap text-muted-foreground sm:first:ps-5"
                            :aria-sort="ariaSort(column.key)"
                            :data-testid="`${testId}-header-${column.key}`"
                        >
                            <button
                                type="button"
                                class="group inline-flex cursor-pointer items-center gap-1 rounded-sm focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                                :data-testid="`${testId}-sort-${column.key}`"
                                @click="sortOn(column)"
                            >
                                <slot name="header" :column="column">{{ column.label }}</slot>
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
                        v-for="(row, index) in visibleRows"
                        :key="rowKey(row)"
                        class="border-border last:border-b-0"
                        :data-testid="`${testId}-row-${index}`"
                    >
                        <th
                            scope="row"
                            class="border-r-0 px-4 py-3 text-start font-normal whitespace-nowrap sm:ps-5"
                            :data-testid="`${testId}-cell-${rowHeader.key}`"
                        >
                            <slot :name="`cell-${rowHeader.key}`" :row="row">
                                <slot name="cell" :row="row" :column="rowHeader">
                                    <span class="text-sm font-medium text-foreground">{{ cellText(rowHeader, row) }}</span>
                                </slot>
                            </slot>
                        </th>
                        <TableCell
                            v-for="column in otherColumns"
                            :key="column.key"
                            class="border-r-0 px-4 py-3 whitespace-nowrap data-[numeric=true]:tabular-nums"
                            :data-numeric="column.numeric"
                            :data-testid="`${testId}-cell-${column.key}`"
                        >
                            <slot :name="`cell-${column.key}`" :row="row">
                                <slot name="cell" :row="row" :column="column">
                                    <span class="text-sm font-medium text-foreground">{{ cellText(column, row) }}</span>
                                </slot>
                            </slot>
                        </TableCell>
                    </TableRow>
                </TableBody>
            </Table>
        </div>
        <slot name="pagination" :page="page" :last-page="lastPage" :go-to-page="goToPage" />
    </div>
</template>
