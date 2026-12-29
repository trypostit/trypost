<script setup lang="ts">
import type { Axis } from '@unovis/ts';
import { VisAxis, VisAxisSelectors } from '@unovis/vue';
import { useMemoize } from '@vueuse/core';
import { computed, useTemplateRef, type ComponentPublicInstance } from 'vue';

import { numericTick } from '@/components/ui/chart';
import { useTickLabelWidth } from '@/components/ui/chart/useTickLabelWidth';
import { fittingTickIndexes } from '@/lib/chartTicks';

/** The horizontal axis of a chart whose x is an index: takes the label of every one and prints the most that fit. */
const props = defineProps<{
    labels: string[];
}>();

const axis = useTemplateRef<ComponentPublicInstance & { component?: Axis<unknown> }>('axis');
const labelWidth = useTickLabelWidth(axis);

const tickValues = computed((): number[] => props.labels.map((_, index) => index));

const tickSpacing = (): number => {
    const scale = axis.value?.component?.xScale;

    if (!scale) {
        return 0;
    }

    return Number(scale(1)) - Number(scale(0));
};

/**
 * Every label is a tick and the ones that do not fit print nothing: Unovis
 * asks for the labels as it draws, the only moment its scale has the width the
 * other axis left for the plot.
 */
const tickFormat = computed(() => {
    const { labels } = props;
    const widths = labels.map(labelWidth.value);
    const labelledAt = useMemoize((spacing: number): number[] => fittingTickIndexes(widths, spacing), { cache: new Map() });

    return numericTick((tick): string => {
        if (labelledAt(tickSpacing()).includes(tick)) {
            return labels[tick];
        }

        return '';
    });
});

const attributes = {
    [VisAxisSelectors.tick]: { 'data-testid': 'chart-x-tick' },
};
</script>

<template>
    <VisAxis
        ref="axis"
        type="x"
        :tick-format="tickFormat"
        :tick-values="tickValues"
        :tick-text-width="Infinity"
        :attributes="attributes"
        :grid-line="false"
        :domain-line="false"
        :tick-line="false"
    />
</template>
