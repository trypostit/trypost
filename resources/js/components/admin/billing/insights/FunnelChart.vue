<script setup lang="ts">
import { IconArrowRight } from '@tabler/icons-vue';
import { useElementSize } from '@vueuse/core';
import { computed, ref, useId, useTemplateRef } from 'vue';

import { percentOf } from '@/lib/admin/format';
import { buildFunnelColumnPaths, funnelShade } from '@/lib/admin/funnelRibbon';
import { blank, clamp, filled } from '@/lib/helpers';
import { formatFullNumber, formatPercent, MISSING_VALUE } from '@/lib/utils';
import type { AdminSignupInsights } from '@/types/admin/billing';

type AdminFunnelStep = AdminSignupInsights['funnel'][number];

const props = defineProps<{
    steps: AdminFunnelStep[];
    testId?: string;
}>();

const COLUMN_MIN_WIDTH = 112;
const RIBBON_HEIGHT = 224;
const PADDING = 28;
const MIN_VISIBLE_RATIO = 0.02;
const EDGE_STROKE_WIDTH = 10;
const EDGE_STROKE_OPACITY = 0.5;
const DIMMED_OPACITY = 0.45;
const BIG_DROP = 50;

const sheenId = `funnel-sheen-${useId()}`;
const sheenFill = `url(#${sheenId})`;

const viewport = useTemplateRef<HTMLElement>('viewport');
const { width: viewportWidth } = useElementSize(viewport);

const contentWidth = computed((): number =>
    Math.max(viewportWidth.value, props.steps.length * COLUMN_MIN_WIDTH, 1),
);

const columnWidth = computed((): number => contentWidth.value / Math.max(props.steps.length, 1));

const centerY = RIBBON_HEIGHT / 2;
const maxHalfHeight = centerY - PADDING;

const first = computed((): number => {
    const [firstStep] = props.steps;

    if (filled(firstStep)) {
        return Math.max(firstStep.count, 1);
    }

    return 1;
});

const halfHeight = (count: number): number => {
    if (count <= 0) {
        return 0;
    }

    return clamp(count / first.value, MIN_VISIBLE_RATIO, 1) * maxHalfHeight;
};

const rightHalfHeight = (index: number, halfLeft: number): number => {
    const next = props.steps[index + 1];

    if (filled(next)) {
        return halfHeight(next.count);
    }

    return halfLeft;
};

const columns = computed(() =>
    props.steps.map((step, index) => {
        const halfLeft = halfHeight(step.count);
        const halfRight = rightHalfHeight(index, halfLeft);
        const x0 = index * columnWidth.value;

        return {
            ...buildFunnelColumnPaths(x0, columnWidth.value, centerY, halfLeft, halfRight),
            color: funnelShade(index, props.steps.length),
            x: x0,
        };
    }),
);

/** Steps are counted on their own, so a step bigger than the one before reads as a gain. */
const lostLabel = (lost: number): string => {
    if (Math.round(lost * 10) === 0) {
        return formatPercent(0, 1);
    }

    if (lost < 0) {
        return `+${formatPercent(-lost, 1)}`;
    }

    return `−${formatPercent(lost, 1)}`;
};

const pillClass = (lost: number): string => {
    if (lost >= BIG_DROP) {
        return 'border-destructive/50 bg-background text-destructive-text font-semibold';
    }

    return 'border-border bg-background text-muted-foreground';
};

/** A step after one nobody reached has no share to lose. */
const boundaryLabel = (previous: number, lost: number): string => {
    if (previous === 0) {
        return MISSING_VALUE;
    }

    return lostLabel(lost);
};

const boundaries = computed(() =>
    props.steps.slice(1).map((step, index) => {
        const previous = props.steps[index].count;
        const lost = percentOf(previous - step.count, previous);

        return {
            style: { left: `${((index + 1) / props.steps.length) * 100}%` },
            label: boundaryLabel(previous, lost),
            pillClass: pillClass(lost),
        };
    }),
);

const ofFirst = (count: number): string => `${formatPercent(percentOf(count, first.value), 1)} of signups`;

const dotStyle = (index: number): { backgroundColor: string } => ({ backgroundColor: funnelShade(index, props.steps.length) });

const gridStyle = computed(() => ({
    width: `${contentWidth.value}px`,
    gridTemplateColumns: `repeat(${props.steps.length}, minmax(0, 1fr))`,
}));

const hovered = ref<number | null>(null);

const hover = (index: number): void => {
    hovered.value = index;
};

const leave = (): void => {
    hovered.value = null;
};

const opacity = (index: number, base: number): number => {
    if (blank(hovered.value)) {
        return base;
    }

    if (hovered.value === index) {
        return base;
    }

    return base * DIMMED_OPACITY;
};

const contentStyle = computed(() => ({ width: `${contentWidth.value}px` }));

const RIBBON_STYLE = { height: `${RIBBON_HEIGHT}px` };

const viewBox = computed((): string => `0 0 ${contentWidth.value} ${RIBBON_HEIGHT}`);
</script>

<template>
    <div ref="viewport" class="overflow-x-auto" :data-testid="testId" @mouseleave="leave">
        <div :style="contentStyle">
            <div class="relative" :style="RIBBON_STYLE">
                <svg
                    :viewBox="viewBox"
                    preserveAspectRatio="none"
                    class="block h-full w-full overflow-visible"
                    role="img"
                    aria-label="Funnel"
                >
                    <defs>
                        <linearGradient :id="sheenId" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stop-color="white" stop-opacity="0.28" />
                            <stop offset="50%" stop-color="white" stop-opacity="0.06" />
                            <stop offset="100%" stop-color="white" stop-opacity="0" />
                        </linearGradient>
                    </defs>
                    <path
                        v-for="(column, index) in columns"
                        :key="`edge-${index}`"
                        :d="column.edgePath"
                        fill="none"
                        :stroke="column.color"
                        :stroke-opacity="opacity(index, EDGE_STROKE_OPACITY)"
                        :stroke-width="EDGE_STROKE_WIDTH"
                        stroke-linejoin="round"
                        stroke-linecap="round"
                    />
                    <path
                        v-for="(column, index) in columns"
                        :key="`fill-${index}`"
                        :d="column.path"
                        :fill="column.color"
                        :fill-opacity="opacity(index, 1)"
                        class="transition-[fill-opacity] duration-150"
                    />
                    <path
                        v-for="(column, index) in columns"
                        :key="`sheen-${index}`"
                        :d="column.path"
                        :fill="sheenFill"
                        :fill-opacity="opacity(index, 1)"
                        class="pointer-events-none"
                    />
                    <rect
                        v-for="(column, index) in columns"
                        :key="`hit-${index}`"
                        :x="column.x"
                        y="0"
                        :width="columnWidth"
                        :height="RIBBON_HEIGHT"
                        fill="transparent"
                        @mouseenter="hover(index)"
                    />
                </svg>

                <template v-for="(boundary, index) in boundaries" :key="index">
                    <span
                        class="pointer-events-none absolute inset-y-2 border-l border-dashed border-border"
                        :style="boundary.style"
                        aria-hidden="true"
                    />
                    <span
                        class="pointer-events-none absolute top-1/2 flex -translate-x-1/2 -translate-y-1/2 items-center gap-1 rounded-full border px-2 py-0.5 text-xs whitespace-nowrap tabular-nums shadow-sm"
                        :class="boundary.pillClass"
                        :style="boundary.style"
                    >
                        {{ boundary.label }}
                        <IconArrowRight class="size-3" aria-hidden="true" />
                    </span>
                </template>
            </div>

            <div class="mt-3 grid" :style="gridStyle">
                <div
                    v-for="(step, index) in steps"
                    :key="step.key"
                    class="flex min-w-0 flex-col gap-0.5 pe-3"
                    :data-testid="`funnel-step-${step.key}`"
                    @mouseenter="hover(index)"
                >
                    <span class="flex min-h-8 min-w-0 items-start gap-1.5">
                        <span
                            class="mt-1 size-2 shrink-0 rounded-full"
                            :style="dotStyle(index)"
                            aria-hidden="true"
                        />
                        <span class="text-xs leading-4 text-muted-foreground">{{ step.label }}</span>
                    </span>
                    <span class="font-heading text-xl leading-7 font-medium text-foreground tabular-nums">{{
                        formatFullNumber(step.count)
                    }}</span>
                    <span class="truncate text-xs text-muted-foreground tabular-nums">{{ ofFirst(step.count) }}</span>
                </div>
            </div>
        </div>
    </div>
</template>
