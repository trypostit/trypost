<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed, type Component } from 'vue';

import PlatformLogo from '@/components/PlatformLogo.vue';
import { filled, isNumber } from '@/lib/helpers';
import { formatFullNumber, formatPercent } from '@/lib/utils';
import type { BarListRow } from '@/types/admin/shared';

const props = withDefaults(
    defineProps<{
        rows: BarListRow[];
        testId: string;
        labelClass?: string;
    }>(),
    { labelClass: 'w-52' },
);

const largestCount = computed((): number => Math.max(1, ...props.rows.map((row) => row.count)));

const barStyle = (row: BarListRow): { width: string } => {
    if (isNumber(row.barPercent)) {
        return { width: `${row.barPercent}%` };
    }

    return { width: `${(row.count / largestCount.value) * 100}%` };
};

const barClass = (row: BarListRow): string => {
    if (filled(row.barClass)) {
        return row.barClass;
    }

    return 'bg-primary-text';
};

const hasShare = (row: BarListRow): boolean => isNumber(row.share);

const rowElement = (row: BarListRow): Component | string => {
    if (filled(row.href)) {
        return Link;
    }

    return 'div';
};

const rowClass = (row: BarListRow): string => {
    if (filled(row.href)) {
        return 'transition-colors hover:bg-muted/60';
    }

    return '';
};
</script>

<template>
    <ul class="flex flex-col border-t border-border py-2" :data-testid="testId">
        <li v-for="row in rows" :key="row.key">
            <component :is="rowElement(row)" :href="row.href" class="flex items-center gap-3 px-4 py-1.5 sm:px-5" :class="rowClass(row)" :data-testid="`${testId}-row-${row.key}`">
                <span class="flex shrink-0 items-center gap-2.5" :class="labelClass">
                    <PlatformLogo v-if="filled(row.platform)" :platform="row.platform" size="xs" />
                    <span class="truncate text-sm text-foreground">{{ row.label }}</span>
                </span>
                <span class="h-2 flex-1 overflow-hidden rounded-full bg-muted">
                    <span class="block h-full rounded-full" :class="barClass(row)" :style="barStyle(row)" />
                </span>
                <span v-if="filled(row.hint)" class="w-28 shrink-0 text-right text-xs text-muted-foreground tabular-nums">{{
                    row.hint
                }}</span>
                <slot name="value" :row="row">
                    <span class="w-14 shrink-0 text-right text-sm font-medium text-foreground tabular-nums">{{
                        formatFullNumber(row.count)
                    }}</span>
                    <span
                        v-if="hasShare(row)"
                        class="w-14 shrink-0 text-right text-sm text-muted-foreground tabular-nums"
                        >{{ formatPercent(row.share, 1) }}</span
                    >
                </slot>
            </component>
        </li>
    </ul>
</template>
