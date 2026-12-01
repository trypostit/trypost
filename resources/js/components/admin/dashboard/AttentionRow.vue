<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { IconArrowRight } from '@tabler/icons-vue';

import { Button } from '@/components/ui/button';
import { filled } from '@/lib/helpers';

withDefaults(
    defineProps<{
        title: string;
        detail: string;
        detailClass?: string;
        href?: string;
        action?: string;
        testId: string;
    }>(),
    { detailClass: 'text-muted-foreground', href: undefined, action: undefined },
);
</script>

<template>
    <li class="flex items-center gap-3 px-4 py-3 sm:px-5" :data-testid="testId">
        <slot name="icon" />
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
