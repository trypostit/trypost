<script setup lang="ts" generic="Tab extends string">
import StatContent from '@/components/admin/shared/StatContent.vue';
import type { StatTab } from '@/types/admin/shared';

defineProps<{
    tabs: StatTab<Tab>[];
    testId: string;
}>();

const model = defineModel<Tab>({ required: true });

const isSelected = (tab: Tab): boolean => model.value === tab;

const select = (tab: Tab): void => {
    model.value = tab;
};

const valueClass = (tab: Tab): string => {
    if (isSelected(tab)) {
        return 'text-foreground';
    }

    return 'text-muted-foreground group-hover:text-foreground';
};
</script>

<template>
    <div class="grid grid-cols-2 border-t border-border md:grid-cols-[repeat(auto-fit,minmax(0,1fr))]">
        <button
            v-for="metric in tabs"
            :key="metric.key"
            type="button"
            :aria-pressed="isSelected(metric.key)"
            class="group relative flex min-w-0 cursor-pointer flex-col gap-2 px-4 py-4 text-start shadow-[1px_0_0_var(--border),0_1px_0_var(--border)] focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring sm:px-5"
            :data-testid="`${testId}-${metric.key}`"
            @click="select(metric.key)"
        >
            <StatContent
                :label="metric.label"
                :value="metric.value"
                :hint="metric.hint"
                :change="metric.change"
                :value-class="valueClass(metric.key)"
            />
            <span
                v-if="isSelected(metric.key)"
                class="absolute inset-x-0 bottom-0 h-0.5 bg-primary-text"
                aria-hidden="true"
            />
        </button>
    </div>
</template>
