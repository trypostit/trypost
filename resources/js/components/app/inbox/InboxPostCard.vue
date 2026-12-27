<script setup lang="ts">
import { IconCheck } from '@tabler/icons-vue';
import { computed } from 'vue';

import PlatformLogo from '@/components/PlatformLogo.vue';
import { inboxItemKey } from '@/lib/app/inbox/filters';
import { answeredCount, answeredShare as shareOfAnswered } from '@/lib/app/inbox/threads';
import { conversationVisuals } from '@/lib/app/inbox/visuals';
import { videoFrameUrl } from '@/lib/app/videoFrame';
import { blank, clamp, filled } from '@/lib/helpers';
import { isVideo } from '@/lib/mediaType';
import type { InboxPostConversation } from '@/types/app/inbox';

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

    if (!first) {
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

    if (!first || thumbnail.value || !isVideo(first)) {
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

const testId = computed(() => `inbox-post-card-${inboxItemKey(props.conversation)}`);

const statusLabel = computed((): { key: string; replacements: Record<string, string> } => {
    if (hasNoComments.value) {
        return { key: 'inbox.posts.no_comments', replacements: {} };
    }

    if (isAnswered.value) {
        return { key: 'inbox.posts.all_answered', replacements: {} };
    }

    return {
        key: 'inbox.posts.progress',
        replacements: { percent: String(answeredShare.value), count: String(props.conversation.open_count) },
    };
});

const answeredShare = computed(() => shareOfAnswered(answeredCount(props.conversation), props.conversation.inbound_count));

const cardClass = computed((): string => {
    if (props.selected) {
        return 'border-primary-text';
    }

    return 'border-border hover:border-border-strong';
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
        class="flex w-full flex-col gap-2 rounded-lg border bg-card px-3 py-2 text-start transition-control focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring"
        :class="cardClass"
        :aria-current="ariaCurrent"
        :aria-description="$t(statusLabel.key, statusLabel.replacements)"
        :data-testid="testId"
        @click="selectCard"
    >
        <span class="flex w-full min-w-0 gap-3">
            <span class="flex min-w-0 flex-1 flex-col gap-1">
                <span class="flex h-4 min-w-0 items-center gap-1">
                    <PlatformLogo
                        v-if="conversation.channel.platform"
                        :platform="conversation.channel.platform"
                        :size="16"
                        class="rounded-md"
                        :class="{ 'opacity-60 grayscale': isAnswered }"
                    />
                    <span
                        class="truncate text-xs leading-3 font-medium max-md:text-sm max-md:leading-[14px]"
                        :class="textClass"
                        >{{ conversation.channel.username }}</span
                    >
                </span>
                <span
                    class="line-clamp-2 h-[42px] min-w-0 text-sm leading-[21px] wrap-anywhere max-md:h-12 max-md:text-base max-md:leading-6"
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
                    class="absolute start-0.5 top-7 rounded-full bg-black/60 px-1 text-[10px] leading-[18px] font-semibold text-white"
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
            class="flex h-[18px] w-full items-center justify-end truncate text-xs leading-[18px] text-muted-foreground"
            data-testid="inbox-post-card-no-comments"
        >
            {{ $t('inbox.posts.no_comments') }}
        </span>
        <span
            v-else-if="isAnswered"
            class="flex h-[18px] w-full items-center justify-end"
        >
            <IconCheck
                class="size-3 text-muted-foreground"
                :aria-label="$t('inbox.posts.all_answered')"
                data-testid="inbox-post-card-answered"
            />
        </span>
        <span v-else class="flex h-[21px] w-full items-center gap-2">
            <span
                class="h-[3px] flex-1 overflow-hidden rounded-full bg-secondary"
                aria-hidden="true"
            >
                <span
                    class="block h-full rounded-full bg-primary-text"
                    :style="{ width: `${answeredShare}%` }"
                />
            </span>
            <span
                class="inline-flex h-[18px] min-w-[18px] items-center justify-center rounded-full px-1 text-xs font-medium tabular-nums max-md:text-sm"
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
