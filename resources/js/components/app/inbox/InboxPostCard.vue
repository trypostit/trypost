<script setup lang="ts">
import { IconCheck } from '@tabler/icons-vue';
import { computed } from 'vue';

import PlatformLogo from '@/components/PlatformLogo.vue';
import { Progress } from '@/components/ui/progress';
import { postCardKey } from '@/lib/app/inbox/filters';
import {
    answeredCount,
    answeredPercentage as shareOfAnswered,
} from '@/lib/app/inbox/threads';
import { conversationVisuals } from '@/lib/app/inbox/visuals';
import { videoFrameUrl } from '@/lib/app/videoFrame';
import { blank, clamp, filled } from '@/lib/helpers';
import { isVideo } from '@/lib/mediaType';
import { channelName } from '@/types/app/channel';
import type { InboxPostConversation } from '@/types/app/inbox';
import { Platform } from '@/types/platform';

const props = defineProps<{
    conversation: InboxPostConversation;
    selected: boolean;
}>();

const emit = defineEmits<{
    select: [conversation: InboxPostConversation];
}>();

const media = computed(() => conversationVisuals(props.conversation));

const thumbnail = computed((): string | null => {
    const first = media.value[0];

    if (!filled(first)) {
        return null;
    }

    if ('thumbnail_url' in first && filled(first.thumbnail_url)) {
        return first.thumbnail_url;
    }

    if (isVideo(first)) {
        return null;
    }

    return first.url;
});

/** A video with no still: its first frame stands in, as on the open post. */
const videoFrame = computed((): string | null => {
    const first = media.value[0];

    if (filled(thumbnail.value)) {
        return null;
    }

    if (!filled(first)) {
        return null;
    }

    if (!isVideo(first)) {
        return null;
    }

    return videoFrameUrl(first);
});

const extraMedia = computed(() => clamp(media.value.length - 1, 0, Infinity));

const hasExtraMedia = computed(() => extraMedia.value > 0);

const hasPreview = computed((): boolean => {
    if (filled(thumbnail.value)) {
        return true;
    }

    return filled(videoFrame.value);
});

/** A post from "Show all posts" nobody has commented on yet. */
const hasNoComments = computed((): boolean => {
    if (blank(props.conversation.id)) {
        return true;
    }

    return props.conversation.inbound_count === 0;
});

const isAnswered = computed(() => props.conversation.open_count === 0);

const NETWORK_LOGO_SIZE = 20;

const YOUTUBE_LOGO_SIZE = 24;

const isYouTube = computed(
    () => props.conversation.channel.platform === Platform.YouTube,
);

const logoSize = computed((): number => {
    if (isYouTube.value) {
        return YOUTUBE_LOGO_SIZE;
    }

    return NETWORK_LOGO_SIZE;
});

/** YouTube's branding forbids changing its logo's colors, so only the other networks fade once answered. */
const logoClass = computed((): string => {
    if (isYouTube.value) {
        return '';
    }

    if (!isAnswered.value) {
        return '';
    }

    return 'opacity-60 grayscale';
});

const testId = computed(
    () => `inbox-post-card-${postCardKey(props.conversation)}`,
);

const answeredPercentage = computed(() =>
    shareOfAnswered(
        answeredCount(props.conversation),
        props.conversation.inbound_count,
    ),
);

const statusLabel = computed(
    (): { key: string; replacements: Record<string, string> } => {
        if (hasNoComments.value) {
            return { key: 'inbox.posts.no_comments', replacements: {} };
        }

        if (isAnswered.value) {
            return { key: 'inbox.posts.all_answered', replacements: {} };
        }

        return {
            key: 'inbox.posts.progress',
            replacements: {
                percent: String(answeredPercentage.value),
                count: String(props.conversation.open_count),
            },
        };
    },
);

const cardClass = computed((): string => {
    if (props.selected) {
        return 'bg-accent';
    }

    return 'hover:bg-muted';
});

const ariaCurrent = computed((): 'true' | undefined => {
    if (props.selected) {
        return 'true';
    }

    return undefined;
});

const textClass = computed((): string => {
    if (isAnswered.value) {
        return 'text-muted-foreground';
    }

    return 'text-foreground';
});

const countClass = computed((): string => {
    if (props.selected) {
        return 'bg-primary-subtle text-primary-text';
    }

    return 'bg-secondary text-foreground';
});

const selectCard = (): void => {
    emit('select', props.conversation);
};
</script>

<template>
    <button
        type="button"
        class="flex w-full flex-col gap-2 rounded-lg px-3 py-2.5 text-start transition-control focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring"
        :class="cardClass"
        :aria-current="ariaCurrent"
        :aria-description="$t(statusLabel.key, statusLabel.replacements)"
        :data-testid="testId"
        @click="selectCard"
    >
        <span class="flex w-full min-w-0 gap-3">
            <span class="flex min-w-0 flex-1 flex-col gap-1">
                <span class="flex h-5 min-w-0 items-center gap-1.5">
                    <PlatformLogo
                        :platform="conversation.channel.platform"
                        :size="logoSize"
                        :class="logoClass"
                        data-testid="inbox-post-card-logo"
                    />
                    <span
                        class="truncate text-xs leading-3 font-medium max-md:text-sm max-md:leading-3.5"
                        :class="textClass"
                        >{{ channelName(conversation.channel) }}</span
                    >
                </span>
                <span
                    class="line-clamp-2 min-w-0 text-sm wrap-anywhere max-md:text-base max-md:leading-6"
                    :class="textClass"
                    >{{ conversation.subject.text }}</span
                >
            </span>
            <span
                v-if="hasPreview"
                class="relative size-12 shrink-0 overflow-hidden rounded bg-muted"
            >
                <img
                    v-if="thumbnail"
                    :src="thumbnail"
                    alt=""
                    class="size-full object-cover"
                    :class="{ 'opacity-60': isAnswered }"
                    loading="lazy"
                />
                <video
                    v-else-if="videoFrame"
                    :src="videoFrame"
                    class="size-full object-cover"
                    :class="{ 'opacity-60': isAnswered }"
                    muted
                    playsinline
                    preload="metadata"
                    data-testid="inbox-post-card-video-frame"
                />
                <span
                    v-if="hasExtraMedia"
                    class="absolute start-0.5 top-7 rounded-full bg-black/60 px-1 text-xs font-medium text-white"
                    >{{
                        $t('inbox.posts.media_more', {
                            count: String(extraMedia),
                        })
                    }}</span
                >
            </span>
        </span>

        <span
            v-if="hasNoComments"
            class="flex h-4.5 w-full items-center justify-end truncate text-xs leading-4.5 text-muted-foreground"
            data-testid="inbox-post-card-no-comments"
        >
            {{ $t('inbox.posts.no_comments') }}
        </span>
        <span
            v-else-if="isAnswered"
            class="flex h-4.5 w-full items-center justify-end"
        >
            <IconCheck
                class="size-3 text-muted-foreground"
                :aria-label="$t('inbox.posts.all_answered')"
                data-testid="inbox-post-card-answered"
            />
        </span>
        <span v-else class="flex h-5 w-full items-center gap-2">
            <Progress
                :model-value="answeredPercentage"
                class="h-0.5 flex-1"
                aria-hidden="true"
            />
            <span
                class="inline-flex h-4.5 min-w-4.5 items-center justify-center rounded-full px-1 text-xs font-medium tabular-nums max-md:text-sm"
                :class="countClass"
                :aria-label="
                    $tChoice('inbox.posts.open', conversation.open_count, {
                        count: String(conversation.open_count),
                    })
                "
                >{{ conversation.open_count }}</span
            >
        </span>
    </button>
</template>
