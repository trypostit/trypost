<script setup lang="ts">
import { CHURN_SIGNALS } from '@/lib/admin/churnRisk';
import type { ChurnSignal } from '@/types/admin/userInsights';

defineProps<{
    signal: ChurnSignal;
}>();
</script>

<template>
    <span
        class="inline-flex items-center gap-1 rounded-md border border-border px-1.5 py-0.5 text-xs whitespace-nowrap text-muted-foreground"
        :data-testid="`churn-signal-${signal}`"
    >
        <component :is="CHURN_SIGNALS[signal].icon" class="size-3.5 shrink-0" aria-hidden="true" />
        {{ CHURN_SIGNALS[signal].label }}
    </span>
</template>
