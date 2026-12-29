import { computed, toValue, type ComputedRef, type MaybeRefOrGetter } from 'vue';

import { useBelowBreakpoint } from '@/composables/useBreakpoint';
import { axisBucketLabel, compactAxisBucketLabel } from '@/lib/bucketLabels';
import { bucketResolution } from '@/lib/chartTicks';

export const useDateAxisLabels = (buckets: MaybeRefOrGetter<{ start: string }[]>): ComputedRef<string[]> => {
    const belowSm = useBelowBreakpoint('sm');

    return computed(() => {
        const given = toValue(buckets);
        const resolution = bucketResolution(given);

        if (belowSm.value) {
            return given.map((bucket) => compactAxisBucketLabel(bucket, resolution));
        }

        return given.map((bucket) => axisBucketLabel(bucket, resolution));
    });
};
