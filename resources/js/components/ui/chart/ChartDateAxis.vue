<script setup lang="ts">
import type { Axis } from '@unovis/ts';
import { VisAxis, VisAxisSelectors } from '@unovis/vue';
import { useMemoize } from '@vueuse/core';
import { computed, useTemplateRef, type ComponentPublicInstance } from 'vue';

import { numericTick } from '@/components/ui/chart';
import { useBelowBreakpoint } from '@/composables/useBreakpoint';
import { useTickLabelWidth } from '@/composables/useTickLabelWidth';
import { axisBucketLabel, compactBucketLabel } from '@/lib/bucketLabels';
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

/**
 * Every bucket is a tick and the ones that do not fit print nothing: Unovis
 * asks for the labels as it draws, the only moment its scale has the width the
 * other axis left for the plot.
 */
const tickFormat = computed(() => {
    const { buckets } = props;
    const compact = belowSm.value;
    const widthOf = labelWidth.value;
    const resolution = bucketResolution(buckets);

    const labelsAt = (indexes: number[]): string[] =>
        indexes.map((index, position) => {
            if (compact) {
                return compactBucketLabel(buckets[index], buckets[indexes[position - 1]], resolution);
            }

            return axisBucketLabel(buckets[index], resolution);
        });

    const labelsFor = useMemoize(
        (width: number): Map<number, string> => {
            const indexes = fittingTickIndexes(buckets.length, width, (candidate) => labelsAt(candidate).map(widthOf));
            const labels = labelsAt(indexes);

            return new Map(indexes.map((index, position) => [index, labels[position]]));
        },
        { cache: new Map() },
    );

    return numericTick((tick): string => labelsFor(bucketWidth()).get(tick) ?? '');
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
