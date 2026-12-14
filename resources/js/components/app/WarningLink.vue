<script setup lang="ts">
import { IconExternalLink } from '@tabler/icons-vue';

/** The action inside a `WarningLine`, drawn as an underlined link at the end of its sentence; with `href` it opens that page in a new tab. */
withDefaults(defineProps<{ disabled?: boolean; href?: string }>(), {
    disabled: false,
    href: undefined,
});

const emit = defineEmits<{ click: [] }>();

const click = (): void => emit('click');
</script>

<template>
    <a
        v-if="href"
        :href="href"
        target="_blank"
        rel="noopener noreferrer"
        class="inline-flex items-center gap-1 font-medium underline underline-offset-2 hover:text-foreground/80"
    >
        <slot />
        <IconExternalLink class="size-3.5 shrink-0" aria-hidden="true" />
    </a>
    <button
        v-else
        type="button"
        class="font-medium underline underline-offset-2 hover:text-foreground/80 disabled:pointer-events-none disabled:opacity-50"
        :disabled="disabled"
        @click="click"
    >
        <slot />
    </button>
</template>
