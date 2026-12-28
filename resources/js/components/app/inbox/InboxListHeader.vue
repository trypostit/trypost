<script setup lang="ts">
defineProps<{
    title: string;
}>();
</script>

<template>
    <div
        class="flex h-12 shrink-0 items-center justify-between gap-2 md:mt-3 md:mb-2 md:h-8"
    >
        <h2 class="text-sm font-medium text-foreground max-md:text-base">
            {{ title }}
        </h2>
        <div v-if="$slots.default" class="flex items-center gap-1">
            <slot />
        </div>
    </div>
</template>
