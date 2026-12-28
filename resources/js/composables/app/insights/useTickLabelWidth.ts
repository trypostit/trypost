import { getPreciseStringLengthPx } from '@unovis/ts';
import { unrefElement, useEventListener, type MaybeComputedElementRef } from '@vueuse/core';
import { computed, ref } from 'vue';

/** The tick labels' font as `ChartContainer` and Unovis draw it. */
const TICK_FONT_SIZE = 11;
const TICK_FONT_WEIGHT = 500;

/** Measures a chart's tick labels in the chart's own font, again once a web font arrives. */
export const useTickLabelWidth = (
    chart: MaybeComputedElementRef,
): {
    labelWidth: (label: string) => number;
    widestLabel: (labels: string[]) => number;
} => {
    const loadedFonts = ref(0);

    useEventListener(document.fonts, 'loadingdone', () => {
        loadedFonts.value++;
    });

    const font = computed((): { family: string; loaded: number } => {
        const element = unrefElement(chart);

        if (!element) {
            return { family: 'sans-serif', loaded: loadedFonts.value };
        }

        return { family: getComputedStyle(element).fontFamily, loaded: loadedFonts.value };
    });

    const labelWidth = (label: string): number =>
        getPreciseStringLengthPx(label, font.value.family, TICK_FONT_SIZE, TICK_FONT_WEIGHT);

    const widestLabel = (labels: string[]): number => Math.max(0, ...labels.map(labelWidth));

    return { labelWidth, widestLabel };
};
