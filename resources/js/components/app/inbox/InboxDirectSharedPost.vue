<script setup lang="ts">
import { IconExternalLink, IconMovie } from '@tabler/icons-vue';
import { computed } from 'vue';

import { getPlatformLabel } from '@/composables/usePlatformLogo';
import { isSharedReel } from '@/lib/app/inbox/directMessages';
import { safeHref } from '@/lib/app/safeHref';
import { blank, filled } from '@/lib/helpers';
import { isVideo } from '@/lib/mediaType';
import type { InboxMediaItem, InboxSharedPostContent } from '@/types/app/inbox';
import type { PlatformValue } from '@/types/platform';

const props = defineProps<{
    post: InboxSharedPostContent;
    visual: InboxMediaItem | null;
    platform: PlatformValue;
    cardOnly: boolean;
}>();

const emit = defineEmits<{
    open: [];
    thumbnailError: [];
}>();

type SharedPostKind = 'reel' | 'post';

const SHARED_POST_LABEL_KEYS: Record<SharedPostKind, string> = {
    reel: 'inbox.direct_messages.content.shared_reel',
    post: 'inbox.direct_messages.content.shared_post',
};

const networkLabel = computed(() => getPlatformLabel(props.platform));
const sharedPostUrl = computed(() => safeHref(props.post.url));
const isReel = computed(() => isSharedReel(props.post));
const isVideoThumbnail = computed(() =>
    isVideo({ type: props.post.thumbnail_type }),
);

const hasSharedPostText = computed((): boolean => {
    if (filled(props.post.title)) {
        return true;
    }

    if (filled(sharedPostUrl.value)) {
        return true;
    }

    return blank(props.visual);
});

const sharedPostKind = computed((): SharedPostKind => {
    if (isReel.value) {
        return 'reel';
    }

    return 'post';
});

const sharedPostLabelKey = computed(
    (): string => SHARED_POST_LABEL_KEYS[sharedPostKind.value],
);

const openVisual = (): void => {
    emit('open');
};

const hideThumbnail = (): void => {
    emit('thumbnailError');
};
</script>

<template>
    <span
        class="flex w-60 max-w-full flex-col overflow-hidden rounded-2xl border border-border bg-card whitespace-normal"
        :class="{
            'mb-1': !cardOnly,
            'pb-2': hasSharedPostText,
        }"
        data-testid="inbox-direct-message-shared-post"
        :data-share-kind="sharedPostKind"
    >
        <button
            v-if="visual"
            type="button"
            :aria-label="$t('common.media_lightbox.open')"
            class="relative block cursor-zoom-in bg-muted"
            data-testid="inbox-direct-message-shared-post-thumbnail"
            @click="openVisual"
        >
            <video
                v-if="isVideoThumbnail"
                :src="visual.url"
                class="block max-h-96 w-full object-cover"
                muted
                playsinline
                preload="metadata"
                @error="hideThumbnail"
            />
            <img
                v-else
                :src="visual.url"
                alt=""
                class="block h-auto max-h-96 w-full object-cover"
                data-testid="inbox-direct-message-shared-post-image"
                loading="lazy"
                @error="hideThumbnail"
            />
            <span
                v-if="isReel"
                class="absolute end-2 top-2 flex size-6 items-center justify-center rounded-full bg-black/60 text-white"
                data-testid="inbox-direct-message-shared-reel-badge"
            >
                <IconMovie
                    class="size-3.5"
                    :aria-label="
                        $t('inbox.direct_messages.content.shared_reel')
                    "
                />
            </span>
        </button>
        <span
            v-if="post.title"
            class="line-clamp-2 px-3 pt-2 text-sm text-foreground"
            >{{ post.title }}</span
        >
        <span
            v-else-if="!visual"
            class="px-3 pt-2 text-sm text-muted-foreground"
            >{{ $t(sharedPostLabelKey) }}</span
        >
        <a
            v-if="sharedPostUrl"
            :href="sharedPostUrl"
            target="_blank"
            rel="noopener noreferrer"
            class="flex items-center gap-1 px-3 pt-1 text-sm text-primary-text hover:underline"
            data-testid="inbox-direct-message-shared-post-link"
        >
            <IconExternalLink class="size-3.5 shrink-0" />
            {{ $t('inbox.message.open_on', { network: networkLabel }) }}
        </a>
    </span>
</template>
