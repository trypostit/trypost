<script setup lang="ts" generic="Tab extends string">
import AdminStatTile from '@/components/admin/shared/AdminStatTile.vue';
import type { AdminMetricTab } from '@/types/admin/shared';

defineProps<{
    tabs: AdminMetricTab<Tab>[];
    testId: string;
}>();

const model = defineModel<Tab>({ required: true });

const isOpen = (tab: Tab): boolean => model.value === tab;

const select = (tab: Tab): void => {
    model.value = tab;
};

const valueClass = (tab: Tab): string => {
    if (isOpen(tab)) {
        return 'text-foreground';
    }

    return 'text-muted-foreground group-hover:text-foreground';
};
</script>

<template>
    <div class="grid grid-cols-2 border-t border-border md:grid-cols-[repeat(auto-fit,minmax(0,1fr))]">
        <button
            v-for="metric in tabs"
            :key="metric.tab"
            type="button"
            :aria-pressed="isOpen(metric.tab)"
            class="group relative flex min-w-0 cursor-pointer flex-col gap-2 px-4 py-4 text-start shadow-[1px_0_0_var(--border),0_1px_0_var(--border)] focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring sm:px-5"
            :data-testid="`${testId}-${metric.tab}`"
            @click="select(metric.tab)"
        >
            <AdminStatTile
                :label="metric.label"
                :value="metric.value"
                :hint="metric.hint"
                :value-class="valueClass(metric.tab)"
            />
            <span
                v-if="isOpen(metric.tab)"
                class="absolute inset-x-0 bottom-0 h-0.5 bg-primary-text"
                aria-hidden="true"
            />
        </button>
    </div>
</template>
