<script setup lang="ts">
import { computed } from 'vue';

import { RISK_LEVELS } from '@/lib/admin/churnRisk';
import type { RiskLevel } from '@/types/admin/userInsights';

const props = defineProps<{
    level: RiskLevel;
}>();

const levelDisplay = computed(() => RISK_LEVELS[props.level]);
</script>

<template>
    <span class="inline-flex items-center gap-1.5 text-sm text-foreground">
        <span class="size-2 rounded-full" :class="levelDisplay.dot" aria-hidden="true" />
        {{ levelDisplay.label }}
    </span>
</template>
