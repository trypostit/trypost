<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { IconArrowRight } from '@tabler/icons-vue';
import type { Component } from 'vue';

import { Button } from '@/components/ui/button';
import { filled } from '@/lib/helpers';

withDefaults(
    defineProps<{
        title: string;
        detail: string;
        detailClass?: string;
        href?: string;
        action?: string;
        warningIcon?: Component;
        testId: string;
    }>(),
    { detailClass: 'text-muted-foreground', href: undefined, action: undefined, warningIcon: undefined },
);
</script>

<template>
    <li class="flex items-center gap-3 px-4 py-3 sm:px-5" :data-testid="testId">
        <slot name="icon">
            <span
                v-if="filled(warningIcon)"
                class="inline-flex size-6 shrink-0 items-center justify-center rounded-md bg-warning/15 text-warning"
            >
                <component :is="warningIcon" class="size-4" />
            </span>
        </slot>
        <div class="grid min-w-0 flex-1">
            <span class="truncate text-sm font-emphasis text-foreground">{{ title }}</span>
            <span class="truncate text-xs" :class="detailClass">{{ detail }}</span>
        </div>
        <Button v-if="filled(href)" variant="outline" size="sm" as-child>
            <Link :href="href">
                {{ action }}
                <IconArrowRight class="size-4" />
            </Link>
        </Button>
    </li>
</template>
