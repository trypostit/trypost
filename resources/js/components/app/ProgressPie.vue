<script setup lang="ts">
import { computed } from 'vue';

const props = withDefaults(
    defineProps<{
        percent: number;
        strokeClass?: string;
        testId?: string;
    }>(),
    { strokeClass: 'stroke-success', testId: undefined },
);

const hasShare = computed(() => props.percent > 0);

const dashArray = computed(() => `${props.percent} 100`);
</script>

<template>
    <svg
        viewBox="0 0 14 14"
        class="size-3.5 shrink-0 -rotate-90"
        aria-hidden="true"
        :data-testid="testId"
        :data-percent="percent"
    >
        <circle
            cx="7"
            cy="7"
            r="6.25"
            fill="none"
            stroke-width="1.5"
            :class="strokeClass"
        />
        <circle
            v-if="hasShare"
            cx="7"
            cy="7"
            r="2.25"
            fill="none"
            stroke-width="4.5"
            pathLength="100"
            :stroke-dasharray="dashArray"
            :class="strokeClass"
        />
    </svg>
</template>
