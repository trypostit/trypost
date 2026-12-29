import { computed, toValue, type ComputedRef, type MaybeRefOrGetter } from 'vue';

import { numericBucketLabel } from '@/lib/bucketLabels';
import { bucketResolution } from '@/lib/chartTicks';

export const useDateAxisLabels = (buckets: MaybeRefOrGetter<{ start: string }[]>): ComputedRef<string[]> =>
    computed(() => {
        const given = toValue(buckets);
        const resolution = bucketResolution(given);

        return given.map((bucket) => numericBucketLabel(bucket, resolution));
    });
