<script setup lang="ts">
import { computed } from 'vue';

import { CHURN_SIGNALS } from '@/lib/admin/churnRisk';
import type { ChurnSignal } from '@/types/admin/userInsights';

const props = defineProps<{
    signal: ChurnSignal;
}>();

const signalDisplay = computed(() => CHURN_SIGNALS[props.signal]);
</script>

<template>
    <span
        class="inline-flex items-center gap-1 rounded-md border border-border px-1.5 py-0.5 text-xs whitespace-nowrap text-muted-foreground"
        :data-testid="`churn-signal-${signal}`"
    >
        <component :is="signalDisplay.icon" class="size-3.5 shrink-0" aria-hidden="true" />
        {{ signalDisplay.label }}
    </span>
</template>
