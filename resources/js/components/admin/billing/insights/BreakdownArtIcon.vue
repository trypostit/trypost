<script setup lang="ts">
import PlatformLogo from '@/components/PlatformLogo.vue';
import { filled } from '@/lib/helpers';
import type { BreakdownArt } from '@/types/admin/billing';

defineProps<{
    art: BreakdownArt;
}>();
</script>

<template>
    <PlatformLogo v-if="filled(art.platform)" :platform="art.platform" size="xs" />
    <span
        v-else
        class="inline-flex size-6 shrink-0 items-center justify-center rounded-md text-sm"
        :class="art.tint"
    >
        <img v-if="art.logo" :src="art.logo" alt="" class="size-4 object-contain" />
        <component :is="art.icon" v-else-if="art.icon" class="size-4 text-neutral-900" />
        <span v-else aria-hidden="true">{{ art.emoji }}</span>
    </span>
</template>
