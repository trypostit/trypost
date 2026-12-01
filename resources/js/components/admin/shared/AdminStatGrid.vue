<script setup lang="ts">
import { computed } from 'vue';

import AdminStatTile from '@/components/admin/shared/AdminStatTile.vue';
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
            <AdminStatTile
                :label="stat.label"
                :value="stat.value"
                :hint="stat.hint"
                :change="stat.change"
                :loading="stat.loading"
                value-class="text-foreground"
                :value-test-id="`admin-stat-${stat.key}-value`"
            />
        </div>
    </div>
</template>
