<script setup lang="ts">
import { IconChevronLeft, IconChevronRight, IconPhoto } from '@tabler/icons-vue';
import { computed, watch, type Component } from 'vue';

import CarouselDots from '@/components/app/posts/previews/CarouselDots.vue';
import VideoPreview from '@/components/app/posts/previews/VideoPreview.vue';
import { isVideoMedia } from '@/composables/app/useMedia';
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
    () => {
        if (currentIndex.value >= props.media.length) {
            currentIndex.value = Math.max(0, props.media.length - 1);
        }
    },
);

const hasMultiple = computed(() => props.media.length > 1);

const goToPrevious = () => {
    if (currentIndex.value > 0) currentIndex.value--;
};

const goToNext = () => {
    if (currentIndex.value < props.media.length - 1) currentIndex.value++;
};

const goToSlide = (index: number) => {
    currentIndex.value = index;
};
</script>

<template>
    <template v-if="media.length > 0">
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

        <template v-if="hasMultiple && showArrows">
            <button
                v-if="currentIndex > 0"
                type="button"
                data-testid="preview-media-previous"
                class="absolute left-2 top-1/2 z-10 flex size-7 -translate-y-1/2 items-center justify-center rounded-full bg-white/85 text-neutral-900 shadow-md ring-1 ring-black/5 backdrop-blur-sm transition-colors hover:bg-white"
                @click="goToPrevious"
            >
                <IconChevronLeft class="size-4" stroke-width="2.5" />
            </button>
            <button
                v-if="currentIndex < media.length - 1"
                type="button"
                data-testid="preview-media-next"
                class="absolute right-2 top-1/2 z-10 flex size-7 -translate-y-1/2 items-center justify-center rounded-full bg-white/85 text-neutral-900 shadow-md ring-1 ring-black/5 backdrop-blur-sm transition-colors hover:bg-white"
                @click="goToNext"
            >
                <IconChevronRight class="size-4" stroke-width="2.5" />
            </button>
        </template>

        <CarouselDots
            v-if="hasMultiple && showDots"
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
