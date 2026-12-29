import type { MaybeComputedElementRef } from '@vueuse/core';
import { computed, toValue, type ComputedRef, type MaybeRefOrGetter } from 'vue';

import { useDateAxisLabels } from '@/components/ui/chart/useDateAxisLabels';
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
    valueLabels: MaybeRefOrGetter<{ left: string[]; right: string[] }>,
    buckets: MaybeRefOrGetter<{ start: string }[]>,
): ComputedRef<ChartMargin> => {
    const labelWidth = useTickLabelWidth(chart);
    const dateLabels = useDateAxisLabels(buckets);
    const belowSm = useBelowBreakpoint('sm');

    const widest = (labels: string[]): number => Math.max(0, ...labels.map(labelWidth.value));

    const axisGutter = (labels: string[]): number => {
        const needed = Math.ceil(widest(labels)) + TICK_LABEL_OFFSET + LABEL_EDGE;

        if (belowSm.value) {
            return needed;
        }

        return Math.max(MARGIN.axis, needed);
    };

    /** The last date is centered on the last bucket, so half of it needs room past the plot. */
    const rightMargin = (labels: string[]): number => {
        if (blank(labels)) {
            return Math.max(MARGIN.edge, Math.ceil(widest(dateLabels.value) / 2) + LABEL_EDGE);
        }

        return axisGutter(labels);
    };

    return computed(() => {
        const { left, right } = toValue(valueLabels);

        return { top: MARGIN.top, right: rightMargin(right), bottom: MARGIN.bottom, left: axisGutter(left) };
    });
};
