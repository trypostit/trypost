<script setup lang="ts">
import { computed } from 'vue';

import {
    getPlatformBadgeLogo,
    getPlatformLabel,
    getPlatformLogo,
    getPlatformLogoAspect,
} from '@/composables/usePlatformLogo';
import { filled, isNumber } from '@/lib/helpers';

type PlatformLogoRing = 'background' | 'card' | 'popover' | 'sidebar';

const props = withDefaults(
    defineProps<{
        platform: string;
        size?: 'xs' | 'sm' | 'md' | 'lg' | number;
        ring?: PlatformLogoRing | null;
        title?: string | null;
    }>(),
    { size: 'md', ring: null, title: undefined },
);

const NAMED_SIZES: Record<'xs' | 'sm' | 'md' | 'lg', number> = {
    xs: 24,
    sm: 40,
    md: 48,
    lg: 64,
};

const RING_CLASSES: Record<PlatformLogoRing, string> = {
    background: 'rounded-full border border-background bg-background',
    card: 'rounded-full border border-card bg-card',
    popover: 'rounded-full border border-popover bg-popover',
    sidebar: 'rounded-full border border-sidebar bg-sidebar',
};

/** YouTube's brand rules: its logo is never shown under 12px high. */
const MIN_LOGO_HEIGHT = 12;

const requestedPixels = computed((): number => {
    if (isNumber(props.size)) {
        return props.size;
    }

    return NAMED_SIZES[props.size];
});

const pixels = computed((): number => {
    const aspect = getPlatformLogoAspect(props.platform);

    if (aspect === 1) {
        return requestedPixels.value;
    }

    return Math.max(requestedPixels.value, Math.ceil(MIN_LOGO_HEIGHT * aspect));
});

const boxStyle = computed(() => ({
    width: `${pixels.value}px`,
    height: `${Math.round(pixels.value / getPlatformLogoAspect(props.platform))}px`,
}));

const ringClass = computed((): string => {
    if (!filled(props.ring)) {
        return '';
    }

    return RING_CLASSES[props.ring];
});

const logo = computed((): string => {
    if (filled(props.ring)) {
        return getPlatformBadgeLogo(props.platform);
    }

    return getPlatformLogo(props.platform);
});

const nativeTitle = computed((): string | undefined => {
    if (props.title === undefined) {
        return getPlatformLabel(props.platform);
    }

    return props.title ?? undefined;
});
</script>

<template>
    <span
        :class="['inline-flex shrink-0 overflow-hidden', ringClass]"
        :style="boxStyle"
        :title="nativeTitle"
    >
        <img
            :src="logo"
            :alt="getPlatformLabel(platform)"
            data-testid="platform-logo"
            class="size-full"
            loading="lazy"
        />
    </span>
</template>
