<script setup lang="ts">
import { filled } from '@/lib/helpers';
import { isImage } from '@/lib/mediaType';
import type { InboxMediaItem } from '@/types/app/inbox';

defineProps<{
    visuals: InboxMediaItem[];
    hasBody: boolean;
}>();

const emit = defineEmits<{
    open: [index: number];
}>();

const showsVisualImage = (item: InboxMediaItem): boolean => {
    if (isImage(item)) {
        return true;
    }

    return filled(item.thumbnail_url);
};

const visualSource = (item: InboxMediaItem): string => {
    if (filled(item.thumbnail_url)) {
        return item.thumbnail_url;
    }

    return item.url;
};

const openVisual = (index: number): void => {
    emit('open', index);
};
</script>

<template>
    <span class="mt-1 flex flex-wrap gap-2" :class="{ 'pt-1': hasBody }">
        <button
            v-for="(item, index) in visuals"
            :key="`${index}-${item.url}`"
            type="button"
            :aria-label="$t('common.media_lightbox.open')"
            class="block size-40 cursor-zoom-in overflow-hidden rounded-lg bg-muted"
            data-testid="inbox-direct-message-media"
            @click="openVisual(index)"
        >
            <img
                v-if="showsVisualImage(item)"
                :src="visualSource(item)"
                alt=""
                class="size-full object-cover"
                data-testid="inbox-direct-message-media-image"
                loading="lazy"
            />
            <video
                v-else
                :src="item.url"
                class="size-full object-cover"
                muted
                preload="metadata"
            />
        </button>
    </span>
</template>
