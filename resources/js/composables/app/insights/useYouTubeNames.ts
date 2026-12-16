import {
    computed,
    inject,
    provide,
    type ComputedRef,
    type InjectionKey,
} from 'vue';

import { isOnlyYouTube, isYouTubeLikes, youtubeNameKey } from '@/lib/app/youtubeNames';

const onlyYouTubeKey: InjectionKey<ComputedRef<boolean>> = Symbol('onlyYouTube');

export const provideInsightsPlatforms = (
    platforms: ComputedRef<string[]>,
): void => {
    provide(
        onlyYouTubeKey,
        computed(() => isOnlyYouTube(platforms.value)),
    );
};

export const useYouTubeNames = (): {
    nameKey: (key: string) => string;
    isLikes: (key: string) => boolean;
} => {
    const onlyYouTube = inject(onlyYouTubeKey, null);

    const isOn = (): boolean => onlyYouTube?.value ?? false;

    return {
        nameKey: (key: string): string => youtubeNameKey(key, isOn()),
        isLikes: (key: string): boolean => isYouTubeLikes(key, isOn()),
    };
};
