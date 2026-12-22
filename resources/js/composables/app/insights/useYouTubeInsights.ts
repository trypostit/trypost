import {
    computed,
    inject,
    provide,
    type ComputedRef,
    type InjectionKey,
} from 'vue';

import { isOnlyYouTube, isYouTubeLikes, WORKED_OUT_METRICS, youtubeNameKey } from '@/lib/app/youtubeNames';
import { filled } from '@/lib/helpers';

const onlyYouTubeKey: InjectionKey<ComputedRef<boolean>> = Symbol('onlyYouTube');

export const provideInsightsPlatforms = (
    platforms: ComputedRef<string[]>,
): void => {
    provide(
        onlyYouTubeKey,
        computed(() => isOnlyYouTube(platforms.value)),
    );
};

/**
 * What Insights shows while only YouTube channels are in view: YouTube's own names, and no number
 * TryPost works out from YouTube data (a change between periods, a rank), which YouTube's API policies forbid.
 */
export const useYouTubeInsights = (): {
    nameKey: (key: string) => string;
    isLikes: (key: string) => boolean;
    showsDerivedMetrics: ComputedRef<boolean>;
    showsMetric: (metric: string) => boolean;
} => {
    const onlyYouTube = inject(onlyYouTubeKey, null);

    const isOn = (): boolean => {
        if (!filled(onlyYouTube)) {
            return false;
        }

        return onlyYouTube.value;
    };

    return {
        nameKey: (key: string): string => youtubeNameKey(key, isOn()),
        isLikes: (key: string): boolean => isYouTubeLikes(key, isOn()),
        showsDerivedMetrics: computed((): boolean => !isOn()),
        showsMetric: (metric: string): boolean => {
            if (!isOn()) {
                return true;
            }

            return !WORKED_OUT_METRICS.includes(metric);
        },
    };
};
