<script setup lang="ts">
import { computed } from 'vue';

import { filled } from '@/lib/helpers';

const props = defineProps<{
    title?: string;
}>();

const bodyClass = computed((): string => {
    if (filled(props.title)) {
        return 'text-muted-foreground';
    }

    return 'text-destructive';
});
</script>

<template>
    <div
        role="alert"
        class="flex flex-col gap-1 rounded-xl border border-destructive/40 bg-destructive/5 px-5 py-3 text-sm sm:px-6"
    >
        <p v-if="filled(title)" class="font-emphasis text-destructive">{{ title }}</p>
        <p :class="bodyClass"><slot /></p>
    </div>
</template>
