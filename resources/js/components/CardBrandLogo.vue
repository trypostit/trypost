<script setup lang="ts">
import { cardBrand } from '@/lib/cardBrands';

defineProps<{ brand: string }>();
</script>

<template>
    <span
        class="inline-flex h-7 w-10 shrink-0 items-center justify-center rounded-[5px] border border-border bg-white text-neutral-700"
        aria-hidden="true"
    >
        <component :is="cardBrand(brand).logo" class="size-6" />
    </span>
</template>
