<script setup lang="ts">
defineProps<{
    envLines: string[];
    testId: string;
}>();
</script>

<template>
    <div class="border-t border-border px-4 py-5 sm:px-5" :data-testid="testId">
        <p class="text-sm text-muted-foreground">
            <slot />
        </p>
        <pre
            class="mt-3 overflow-x-auto rounded-lg bg-muted px-3 py-2 text-xs text-foreground"
        ><code v-for="line in envLines" :key="line" class="block">{{ line }}</code></pre>
    </div>
</template>
