<script setup lang="ts">
import { RISK_LEVELS } from '@/lib/admin/churnRisk';
import type { RiskLevel } from '@/types/admin/userInsights';

defineProps<{
    level: RiskLevel;
}>();
</script>

<template>
    <span class="inline-flex items-center gap-1.5 text-sm text-foreground">
        <span class="size-2 rounded-full" :class="RISK_LEVELS[level].dot" aria-hidden="true" />
        {{ RISK_LEVELS[level].label }}
    </span>
</template>
