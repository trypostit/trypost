import { getPreciseStringLengthPx } from '@unovis/ts';
import { unrefElement, useEventListener, type MaybeComputedElementRef } from '@vueuse/core';
import { computed, ref, type ComputedRef } from 'vue';

/** The tick labels' font as `ChartContainer` and Unovis draw it. */
const TICK_FONT_SIZE = 11;
const TICK_FONT_WEIGHT = 500;

/** Measures tick labels in the font of the element they are drawn in, again once a web font arrives. */
export const useTickLabelWidth = (
    target: MaybeComputedElementRef,
): ComputedRef<(label: string) => number> => {
    const loadedFonts = ref(0);

    useEventListener(document.fonts, 'loadingdone', () => {
        loadedFonts.value++;
    });

    return computed(() => {
        void loadedFonts.value;
        const element = unrefElement(target);

        if (!element) {
            return () => 0;
        }

        const { fontFamily } = getComputedStyle(element);

        return (label: string) => getPreciseStringLengthPx(label, fontFamily, TICK_FONT_SIZE, TICK_FONT_WEIGHT);
    });
};
