<script setup lang="ts">
import { IconCheck } from '@tabler/icons-vue';
import { computed } from 'vue';

import AppLogo from '@/components/app/AppLogo.vue';
import { filled } from '@/lib/helpers';
import type { Integration } from '@/types/app/integration';
import type { BrandLogo } from '@/types/brand-logo';

const props = defineProps<{ integration: Integration; connected: boolean }>();

const logos = computed((): BrandLogo[] => {
    if (filled(props.integration.heroLogos)) {
        return props.integration.heroLogos;
    }

    return [props.integration];
});
</script>

<template>
    <div
        class="flex h-40 items-center justify-center gap-3 overflow-hidden rounded-xl bg-primary-subtle px-4 sm:h-44"
        aria-hidden="true"
        data-testid="integration-hero"
    >
        <span
            class="inline-flex size-12 shrink-0 items-center justify-center rounded-xl bg-background sm:size-16 sm:rounded-2xl"
        >
            <AppLogo variant="mark" class="text-[24px] sm:text-[30px]" />
        </span>
        <span
            v-if="connected"
            class="inline-flex size-7 shrink-0 items-center justify-center rounded-full bg-success text-background"
        >
            <IconCheck class="size-4" />
        </span>
        <span
            v-else
            class="w-10 shrink-0 border-t-2 border-dashed border-primary-text/40 sm:w-16"
        />
        <span class="flex shrink-0 gap-2">
            <span
                v-for="(brand, position) in logos"
                :key="position"
                class="inline-flex size-12 shrink-0 items-center justify-center rounded-xl bg-background sm:size-16 sm:rounded-2xl"
            >
                <component
                    :is="brand.logo"
                    :class="['size-6 text-foreground sm:size-8', brand.logoClass]"
                />
            </span>
        </span>
    </div>
</template>
