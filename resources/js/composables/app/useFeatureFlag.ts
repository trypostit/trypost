import { usePage } from '@inertiajs/vue3';
import { computed, type ComputedRef } from 'vue';

import type { FeatureFlag } from '@/types/app/feature-flags';

export const useFeatureFlag = (flag: FeatureFlag): ComputedRef<boolean> => {
    const page = usePage();

    return computed((): boolean => {
        const flags = page.props.featureFlags;

        if (!flags) {
            return false;
        }

        return flags[flag] === true;
    });
};
