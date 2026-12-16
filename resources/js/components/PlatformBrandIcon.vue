<script setup lang="ts">
import PlatformLogo from '@/components/PlatformLogo.vue';

withDefaults(
    defineProps<{
        platform: string;
        size?: number;
    }>(),
    { size: 18 },
);
</script>

<template>
    <PlatformLogo :platform="platform" :size="size" :title="null" />
</template>
