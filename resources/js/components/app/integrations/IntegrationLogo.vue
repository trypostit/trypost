<script setup lang="ts">
import type { BrandLogo } from '@/types/brand-logo';

defineProps<{ integration: BrandLogo }>();
</script>

<template>
    <span
        class="inline-flex size-12 shrink-0 items-center justify-center rounded-lg border border-border bg-background"
        aria-hidden="true"
    >
        <component
            :is="integration.logo"
            :class="['size-6 text-foreground', integration.logoClass]"
        />
    </span>
</template>
