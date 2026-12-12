<script setup lang="ts">
import MetricChange from '@/components/analytics/MetricChange.vue';
import { filled } from '@/lib/helpers';

defineProps<{
    value: string;
    change: number | null;
    changeLabel: string;
}>();
</script>

<template>
    <span class="inline-flex items-center gap-2.5">
        <span class="text-sm font-medium text-foreground">{{ value }}</span>
        <MetricChange v-if="filled(change)" :change="change" :label="changeLabel" compact />
    </span>
</template>
