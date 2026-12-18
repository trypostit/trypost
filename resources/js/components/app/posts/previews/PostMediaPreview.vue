<script setup lang="ts">
import { IconPhoto } from '@tabler/icons-vue';
import { computed, watch, type Component } from 'vue';

import CarouselArrows from '@/components/app/posts/previews/CarouselArrows.vue';
import CarouselDots from '@/components/app/posts/previews/CarouselDots.vue';
import VideoPreview from '@/components/app/posts/previews/VideoPreview.vue';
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

watch(
    () => props.media.length,
    (total) => {
        if (currentIndex.value >= total) {
            currentIndex.value = Math.max(0, total - 1);
        }
    },
);

const hasMultiple = computed((): boolean => props.media.length > 1);

const showsArrows = computed((): boolean => {
    if (!hasMultiple.value) {
        return false;
    }

    return props.showArrows;
});

const showsDots = computed((): boolean => {
    if (!hasMultiple.value) {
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
        <template v-for="(item, index) in media" :key="item.id">
            <VideoPreview
                v-if="isVideoMedia(item) && index === currentIndex"
                :media="item"
                :video-class="mediaClass"
            />
            <img
                v-else-if="index === currentIndex"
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

        <CarouselDots
            v-if="showsDots"
            class="absolute bottom-2 left-1/2 -translate-x-1/2"
            :media="media"
            :active="currentIndex"
            :active-class="dotActiveClass"
            :inactive-class="dotInactiveClass"
            selectable
            data-testid="preview-media-dots"
            @select="goToSlide"
        />
    </template>

    <div v-else :class="placeholderClass">
        <component :is="placeholderIcon" class="h-12 w-12 text-muted-foreground/40" />
    </div>
</template>
