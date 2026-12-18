import { computed, ref, toValue, watch, type MaybeRefOrGetter, type Ref } from 'vue';

import type { MediaItem } from '@/types/app/media';

export const usePreviewCarousel = (
    media: MaybeRefOrGetter<MediaItem[]>,
    currentSlide: Ref<number> = ref(0),
) => {
    const total = computed((): number => toValue(media).length);

    watch(total, (count) => {
        if (currentSlide.value >= count) {
            currentSlide.value = Math.max(0, count - 1);
        }
    });

    const isCarousel = computed((): boolean => total.value > 1);

    const currentMedia = computed((): MediaItem[] =>
        toValue(media).slice(currentSlide.value, currentSlide.value + 1),
    );

    return { currentSlide, isCarousel, currentMedia };
};
