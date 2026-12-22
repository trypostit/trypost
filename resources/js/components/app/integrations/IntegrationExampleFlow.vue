<script setup lang="ts">
import { IconArrowRight } from '@tabler/icons-vue';

import AppLogo from '@/components/app/AppLogo.vue';
import type { BrandLogo } from '@/types/brand-logo';

defineProps<{ app: BrandLogo; startsInTryPost?: boolean }>();
</script>

<template>
    <span class="flex items-center gap-2" aria-hidden="true">
        <component
            :is="app.logo"
            :class="[
                'size-6 text-foreground',
                app.logoClass,
                { 'order-last': startsInTryPost },
            ]"
        />
        <IconArrowRight
            class="size-4 text-muted-foreground rtl:-scale-x-100"
        />
        <AppLogo
            variant="mark"
            :class="['text-[21px]', { 'order-first': startsInTryPost }]"
        />
    </span>
</template>
