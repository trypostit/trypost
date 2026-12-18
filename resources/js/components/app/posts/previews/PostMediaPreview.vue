<script setup lang="ts">
import { IconPhoto } from '@tabler/icons-vue';
import { computed, type Component } from 'vue';

import CarouselArrows from '@/components/app/posts/previews/CarouselArrows.vue';
import CarouselDots from '@/components/app/posts/previews/CarouselDots.vue';
import VideoPreview from '@/components/app/posts/previews/VideoPreview.vue';
import { usePreviewCarousel } from '@/composables/app/posts/usePreviewCarousel';
import { isVideoMedia } from '@/composables/app/useMedia';
import { filled } from '@/lib/helpers';
import type { MediaItem } from '@/types/app/media';

interface Props {
    media: MediaItem[];
    placeholderIcon?: Component;
    showArrows?: boolean;
    showDots?: boolean;
    dotActiveClass?: string;
    dotInactiveClass?: string;
    mediaClass?: string;
    placeholderClass?: string;
}

const props = withDefaults(defineProps<Props>(), {
    placeholderIcon: () => IconPhoto,
    showArrows: true,
    showDots: true,
    dotActiveClass: 'bg-white',
    dotInactiveClass: 'bg-white/50 hover:bg-white/70',
    mediaClass: 'w-full h-full object-cover',
    placeholderClass: 'w-full h-full flex items-center justify-center bg-muted',
});

const currentIndex = defineModel<number>('index', { default: 0 });

const { isCarousel, currentMedia } = usePreviewCarousel(() => props.media, currentIndex);

const showsArrows = computed((): boolean => {
    if (!isCarousel.value) {
        return false;
    }

    return props.showArrows;
});

const showsDots = computed((): boolean => {
    if (!isCarousel.value) {
        return false;
    }

    return props.showDots;
});

const goToSlide = (index: number): void => {
    currentIndex.value = index;
};
</script>

<template>
    <template v-if="filled(media)">
        <template v-for="item in currentMedia" :key="item.id">
            <VideoPreview
                v-if="isVideoMedia(item)"
                :media="item"
                :video-class="mediaClass"
            />
            <img
                v-else
                :src="item.url"
                :alt="item.original_filename"
                :class="mediaClass"
            />
        </template>

        <CarouselArrows
            v-if="showsArrows"
            v-model:index="currentIndex"
            :total="media.length"
        />

        <div
            v-if="showsDots"
            class="absolute bottom-2 left-1/2 -translate-x-1/2"
            data-testid="preview-media-dots"
        >
            <CarouselDots
                :media="media"
                :active="currentIndex"
                :active-class="dotActiveClass"
                :inactive-class="dotInactiveClass"
                selectable
                @select="goToSlide"
            />
        </div>
    </template>

    <div v-else :class="placeholderClass">
        <component :is="placeholderIcon" class="h-12 w-12 text-muted-foreground/40" />
    </div>
</template>
