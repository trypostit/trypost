import type { MaybeComputedElementRef } from '@vueuse/core';
import { computed, toValue, type ComputedRef, type MaybeRefOrGetter } from 'vue';

import { useTickLabelWidth } from '@/components/ui/chart/useTickLabelWidth';
import { useBelowBreakpoint } from '@/composables/useBreakpoint';
import { blank } from '@/lib/helpers';

type ChartMargin = { top: number; right: number; bottom: number; left: number };

const MARGIN = { top: 12, bottom: 28, axis: 56, edge: 12 };
/** Unovis draws a value label this far from the plot: its tick size (6) and padding (8). */
const TICK_LABEL_OFFSET = 14;
const LABEL_EDGE = 2;

/**
 * The margin of a chart with a value axis on each side. Unovis takes one value
 * axis per container, so such a chart lays two over each other, and only a
 * margin given to both keeps their plots aligned.
 */
export const useChartMargin = (
    chart: MaybeComputedElementRef,
    labels: MaybeRefOrGetter<{ left: string[]; right: string[]; bottom: string[] }>,
): ComputedRef<ChartMargin> => {
    const labelWidth = useTickLabelWidth(chart);
    const belowSm = useBelowBreakpoint('sm');

    const widest = (texts: string[]): number => Math.max(0, ...texts.map(labelWidth.value));

    const axisGutter = (texts: string[]): number => {
        const needed = Math.ceil(widest(texts)) + TICK_LABEL_OFFSET + LABEL_EDGE;

        if (belowSm.value) {
            return needed;
        }

        return Math.max(MARGIN.axis, needed);
    };

    /** The last label under the plot is centered on its end, so half of it needs room past it. */
    const rightMargin = (right: string[], bottom: string[]): number => {
        if (blank(right)) {
            return Math.max(MARGIN.edge, Math.ceil(widest(bottom) / 2) + LABEL_EDGE);
        }

        return axisGutter(right);
    };

    return computed(() => {
        const { left, right, bottom } = toValue(labels);

        return { top: MARGIN.top, right: rightMargin(right, bottom), bottom: MARGIN.bottom, left: axisGutter(left) };
    });
};
