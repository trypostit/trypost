<script setup lang="ts">
import MetricChange from '@/components/analytics/MetricChange.vue';
import { Skeleton } from '@/components/ui/skeleton';
import { filled } from '@/lib/helpers';
import type { AdminChange } from '@/types/admin/shared';

defineProps<{
    label: string;
    value: string;
    hint?: string;
    change?: AdminChange | null;
    loading?: boolean;
    valueClass: string;
    valueTestId?: string;
}>();
</script>

<template>
    <span class="contents">
        <span class="flex min-h-6 items-center truncate text-sm text-muted-foreground">{{
            label
        }}</span>
        <span class="flex flex-wrap items-baseline gap-x-2">
            <Skeleton v-if="loading" class="h-8 w-24" :data-testid="valueTestId" aria-busy="true" />
            <span
                v-else
                class="font-heading text-2xl leading-8 font-medium tabular-nums transition-colors"
                :class="valueClass"
                :data-testid="valueTestId"
                >{{ value }}</span
            >
            <MetricChange
                v-if="filled(change)"
                :change="change.value"
                :label="change.label"
                :inverted="change.inverted"
                compact
            />
        </span>
        <span v-if="filled(hint)" class="text-xs text-muted-foreground">{{ hint }}</span>
    </span>
</template>
