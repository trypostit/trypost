<script setup lang="ts">
import { computed } from 'vue';

import { filled } from '@/lib/helpers';
import type { AdminStat } from '@/types/admin/shared';

const props = defineProps<{
    stats: AdminStat[];
    flushTop?: boolean;
}>();

const gridClass = computed((): string => {
    if (props.flushTop) {
        return '';
    }

    return 'border-t border-border';
});
</script>

<template>
    <div
        class="grid grid-cols-2 md:grid-cols-[repeat(auto-fit,minmax(0,1fr))]"
        :class="gridClass"
    >
        <div
            v-for="stat in stats"
            :key="stat.key"
            class="flex min-w-0 flex-col gap-2 px-4 py-4 shadow-[1px_0_0_var(--border),0_1px_0_var(--border)] sm:px-5"
            :data-testid="`admin-stat-${stat.key}`"
        >
            <span class="flex min-h-6 items-center truncate text-sm text-muted-foreground">{{
                stat.label
            }}</span>
            <span
                class="font-heading text-2xl leading-8 font-medium text-foreground tabular-nums"
                :data-testid="`admin-stat-${stat.key}-value`"
                >{{ stat.value }}</span
            >
            <span v-if="filled(stat.hint)" class="text-xs text-muted-foreground">{{ stat.hint }}</span>
        </div>
    </div>
</template>
