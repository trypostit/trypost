<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { IconArrowRight } from '@tabler/icons-vue';
import { computed, type Component } from 'vue';

import { Button } from '@/components/ui/button';
import { filled } from '@/lib/helpers';

const props = withDefaults(
    defineProps<{
        title: string;
        detail: string;
        tone?: 'muted' | 'danger';
        href?: string;
        actionLabel?: string;
        warningIcon?: Component;
        /** The link leaves the Inertia app (Horizon), so it loads as a full page. */
        external?: boolean;
        testId: string;
    }>(),
    { tone: 'muted', href: undefined, actionLabel: undefined, warningIcon: undefined, external: false },
);

const linkElement = computed((): Component | string => {
    if (props.external) {
        return 'a';
    }

    return Link;
});

const detailClass = computed((): string => {
    if (props.tone === 'danger') {
        return 'text-destructive';
    }

    return 'text-muted-foreground';
});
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
            <component :is="linkElement" :href="href" :data-testid="`${testId}-link`">
                {{ actionLabel }}
                <IconArrowRight class="size-4" />
            </component>
        </Button>
    </li>
</template>
