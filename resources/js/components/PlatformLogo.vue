<script setup lang="ts">
import { computed, onMounted, onUpdated, useId, useTemplateRef } from 'vue';

import {
    getPlatformLabel,
    getPlatformLogo,
    getPlatformLogoAspect,
    getPlatformLogoTile,
    type PlatformLogoTile,
    WHITE_MARK_CLASSES,
} from '@/composables/usePlatformLogo';
import { filled, isNumber } from '@/lib/helpers';
import { scopeSvgIds, scopeSvgStyles } from '@/lib/svgIds';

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
    background: 'border border-background bg-background',
    card: 'border border-card bg-card',
    popover: 'border border-popover bg-popover',
    sidebar: 'border border-sidebar bg-sidebar',
};

const CORNER = 0.22;

const root = useTemplateRef<HTMLElement>('root');
const idPrefix = `platform-logo-${useId()}`;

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

const tile = computed((): PlatformLogoTile => {
    const ownTile = getPlatformLogoTile(props.platform);

    if (filled(props.ring) && filled(ownTile.badge)) {
        return ownTile.badge;
    }

    return ownTile;
});

const tileHeight = computed((): number =>
    Math.round(pixels.value / getPlatformLogoAspect(props.platform)),
);

const tileRadius = computed((): number =>
    Math.max(2, Math.round(tileHeight.value * CORNER)),
);

const ringClass = computed((): string => {
    if (!filled(props.ring)) {
        return '';
    }

    return RING_CLASSES[props.ring];
});

const boxRadius = computed((): string => {
    if (isRound.value) {
        return '50%';
    }

    return `${tileRadius.value}px`;
});

const boxStyle = computed(() => ({
    width: `${pixels.value}px`,
    height: `${tileHeight.value}px`,
    borderRadius: boxRadius.value,
}));

const isRound = computed((): boolean => {
    if (props.ring) {
        return true;
    }

    return tile.value.round === true;
});

const logoClass = computed((): string => {
    const mark = tile.value.whiteMark;

    if (!filled(mark)) {
        return '';
    }

    return WHITE_MARK_CLASSES[mark];
});

/** Pinterest's white sits just inside its red circle, so no white shows on the circle's smoothed edge. */
const ROUND_GROUND_REACH = '92%';

const tileStyle = computed(() => {
    const padding = `${Math.round(pixels.value * tile.value.inset)}px`;
    const ground = tile.value.ground;

    if (tile.value.round && filled(ground)) {
        return {
            padding,
            borderRadius: '50%',
            backgroundImage: `radial-gradient(circle closest-side, ${ground} ${ROUND_GROUND_REACH}, transparent ${ROUND_GROUND_REACH})`,
        };
    }

    return {
        padding,
        borderRadius: boxRadius.value,
        backgroundColor: ground ?? undefined,
    };
});

const artwork = computed((): Record<string, string> => {
    const viewBox = tile.value.viewBox;

    if (!filled(viewBox)) {
        return {};
    }

    return { viewBox };
});

const nativeTitle = computed((): string | undefined => {
    if (props.title === undefined) {
        return getPlatformLabel(props.platform);
    }

    return props.title ?? undefined;
});

const scopeLogoIds = (): void => {
    if (!filled(root.value)) {
        return;
    }

    scopeSvgIds(root.value, idPrefix);
    scopeSvgStyles(root.value, idPrefix);
};

onMounted(scopeLogoIds);
onUpdated(scopeLogoIds);
</script>

<template>
    <span
        ref="root"
        :class="['inline-flex shrink-0', ringClass]"
        :style="boxStyle"
        :title="nativeTitle"
    >
        <span
            class="flex size-full items-center justify-center overflow-hidden"
            :style="tileStyle"
        >
            <component
                :is="getPlatformLogo(platform)"
                role="img"
                :aria-label="getPlatformLabel(platform)"
                data-testid="platform-logo"
                v-bind="artwork"
                :class="['size-full', logoClass]"
            />
        </span>
    </span>
</template>
