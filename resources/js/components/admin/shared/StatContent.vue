<script setup lang="ts">
import { filled } from '@/lib/helpers';

defineProps<{
    label: string;
    value: string;
    hint?: string;
    valueClass: string;
    valueTestId?: string;
}>();
</script>

<template>
    <span class="contents">
        <span class="flex min-h-6 items-center truncate text-sm text-muted-foreground">{{ label }}</span>
        <span
            class="font-heading text-2xl leading-8 font-medium tabular-nums transition-colors"
            :class="valueClass"
            :data-testid="valueTestId"
            >{{ value }}</span
        >
        <span v-if="filled(hint)" class="text-xs text-muted-foreground">{{ hint }}</span>
    </span>
</template>
