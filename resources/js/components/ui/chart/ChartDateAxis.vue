<script setup lang="ts">
import type { Axis } from '@unovis/ts';
import { VisAxis, VisAxisSelectors } from '@unovis/vue';
import { useMemoize } from '@vueuse/core';
import { computed, useTemplateRef, type ComponentPublicInstance } from 'vue';

import { numericTick } from '@/components/ui/chart';
import { useBelowBreakpoint } from '@/composables/useBreakpoint';
import { useTickLabelWidth } from '@/composables/useTickLabelWidth';
import { axisBucketLabel, compactAxisBucketLabel } from '@/lib/bucketLabels';
import { bucketResolution, fittingTickIndexes } from '@/lib/chartTicks';

/** The date axis of a chart whose x is the index of a bucket. */
const props = defineProps<{
    buckets: { start: string }[];
}>();

const axis = useTemplateRef<ComponentPublicInstance & { component?: Axis<unknown> }>('axis');
const labelWidth = useTickLabelWidth(axis);
const belowSm = useBelowBreakpoint('sm');

const tickValues = computed((): number[] => props.buckets.map((_, index) => index));

const bucketWidth = (): number => {
    const scale = axis.value?.component?.xScale;

    if (!scale) {
        return 0;
    }

    return Number(scale(1)) - Number(scale(0));
};

const labels = computed((): string[] => {
    const resolution = bucketResolution(props.buckets);

    if (belowSm.value) {
        return props.buckets.map((bucket) => compactAxisBucketLabel(bucket, resolution));
    }

    return props.buckets.map((bucket) => axisBucketLabel(bucket, resolution));
});

/**
 * Every bucket is a tick and the ones that do not fit print nothing: Unovis
 * asks for the labels as it draws, the only moment its scale has the width the
 * other axis left for the plot.
 */
const tickFormat = computed(() => {
    const texts = labels.value;
    const widths = texts.map(labelWidth.value);
    const labelledAt = useMemoize((width: number): number[] => fittingTickIndexes(widths, width), { cache: new Map() });

    return numericTick((tick): string => {
        if (labelledAt(bucketWidth()).includes(tick)) {
            return texts[tick];
        }

        return '';
    });
});

const attributes = {
    [VisAxisSelectors.tick]: { 'data-testid': 'chart-date-tick' },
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
