<script setup lang="ts">
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';

withDefaults(
    defineProps<{
        label: string;
        side?: 'top' | 'right' | 'bottom' | 'left';
        wrapsTrigger?: boolean;
        disabled?: boolean;
    }>(),
    { side: 'top', wrapsTrigger: false, disabled: false },
);
</script>

<template>
    <Tooltip :disabled="disabled">
        <TooltipTrigger as-child>
            <span v-if="wrapsTrigger" class="inline-flex max-w-full min-w-0">
                <slot />
            </span>
            <slot v-else />
        </TooltipTrigger>
        <TooltipContent :side="side" data-testid="inbox-tooltip">
            {{ label }}
        </TooltipContent>
    </Tooltip>
</template>
