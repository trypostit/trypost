<script setup lang="ts">
import {
    IconAt,
    IconExternalLink,
    IconHistory,
    IconLoader,
    IconMovie,
    IconPaperclip,
} from '@tabler/icons-vue';
import { computed, ref } from 'vue';

import ChannelAvatar from '@/components/app/ChannelAvatar.vue';
import InboxLinkedText from '@/components/app/inbox/InboxLinkedText.vue';
import MediaLightbox from '@/components/app/media/MediaLightbox.vue';
import { Button } from '@/components/ui/button';
import { useAvatarFallback } from '@/composables/app/inbox/useAvatarFallback';
import { getPlatformLabel } from '@/composables/usePlatformLogo';
import date from '@/date';
import {
    hasSharedPostPreview,
    isSharedReel,
    isStoryContent,
    isUnavailableMessage,
    unavailableMessageKeys,
} from '@/lib/app/inbox/directMessages';
import { isOutbound as isOutboundMessage } from '@/lib/app/inbox/threads';
import { isImageOrVideo } from '@/lib/app/inbox/visuals';
import { safeHref } from '@/lib/app/safeHref';
import { blank, filled, transform } from '@/lib/helpers';
import { isImage, isVideo, type MediaType } from '@/lib/mediaType';
import {
    InboxDeliveryStatus,
    InboxDirectMessageContentType,
    type InboxAttachmentContent,
    type InboxSharedPostContent,
    type InboxStoryContent,
    type InboxMediaItem,
    type InboxDirectMessage,
} from '@/types/app/inbox';
import type { PlatformValue } from '@/types/platform';

const STATUSES_WITH_META: (InboxDeliveryStatus | null)[] = [
    InboxDeliveryStatus.Sending,
    InboxDeliveryStatus.Failed,
];

const props = defineProps<{
    message: InboxDirectMessage;
    platform: PlatformValue;
    participantName: string;
    canRetry: boolean;
    retrying: boolean;
    retryError?: string;
    startsRun: boolean;
    endsRun: boolean;
}>();

const emit = defineEmits<{
    retry: [message: InboxDirectMessage];
}>();

type SharedPostKind = 'reel' | 'post';

const SHARED_POST_LABEL_KEYS: Record<SharedPostKind, string> = {
    reel: 'inbox.direct_messages.content.shared_reel',
    post: 'inbox.direct_messages.content.shared_post',
};

interface StoryLine {
    labelKey: string;
    testId: string;
}

const STORY_LINES: Record<InboxStoryContent['type'], StoryLine> = {
    [InboxDirectMessageContentType.StoryReply]: {
        labelKey: 'inbox.direct_messages.content.story_reply',
        testId: 'inbox-direct-message-story-reply',
    },
    [InboxDirectMessageContentType.StoryMention]: {
        labelKey: 'inbox.direct_messages.content.story_mention',
        testId: 'inbox-direct-message-story-mention',
    },
};

const { avatarSrc } = useAvatarFallback();

const networkLabel = computed(() => getPlatformLabel(props.platform));
const isOutbound = computed(() => isOutboundMessage(props.message));
const isSending = computed(
    () => props.message.delivery_status === InboxDeliveryStatus.Sending,
);
const isFailed = computed(
    () => props.message.delivery_status === InboxDeliveryStatus.Failed,
);
const isRemoved = computed(() => filled(props.message.removed_at));
const media = computed(() => props.message.media ?? []);
const content = computed(() => props.message.content);
const unavailableKeys = computed(() => unavailableMessageKeys(props.platform));

const sharedPost = computed((): InboxSharedPostContent | null => {
    if (content.value?.type !== InboxDirectMessageContentType.SharedPost) {
        return null;
    }

    if (hasSharedPostPreview(content.value)) {
        return content.value;
    }

    if (filled(content.value.url)) {
        return content.value;
    }

    return null;
});
const sharedPostUrl = computed(() => safeHref(sharedPost.value?.url));
const isReel = computed((): boolean => {
    if (!filled(sharedPost.value)) {
        return false;
    }

    return isSharedReel(sharedPost.value);
});
const isVideoThumbnail = computed(() =>
    isVideo({ type: sharedPost.value?.thumbnail_type }),
);
const story = computed((): InboxStoryContent | null => {
    if (isStoryContent(content.value)) {
        return content.value;
    }

    return null;
});
const storyUrl = computed(() => safeHref(story.value?.url));

const isStoryReply = computed(
    () => story.value?.type === InboxDirectMessageContentType.StoryReply,
);
const attachment = computed((): InboxAttachmentContent | null => {
    if (content.value?.type === InboxDirectMessageContentType.Attachment) {
        return content.value;
    }

    return null;
});
const attachmentUrl = computed(() => safeHref(attachment.value?.url));
const visuals = computed(() => media.value.filter(isImageOrVideo));
const hasThumbnailFailed = ref(false);
const sharedVisualType = computed((): MediaType => {
    if (isVideoThumbnail.value) {
        return 'video';
    }

    return 'image';
});
const sharedVisual = computed(() => {
    const url = sharedPost.value?.thumbnail_url;

    if (hasThumbnailFailed.value) {
        return null;
    }

    if (!filled(url)) {
        return null;
    }

    return { type: sharedVisualType.value, url, thumbnail_url: null };
});
const hasSharedPostText = computed((): boolean => {
    if (filled(sharedPost.value?.title)) {
        return true;
    }

    if (filled(sharedPostUrl.value)) {
        return true;
    }

    return blank(sharedVisual.value);
});
const lightboxItems = computed(() => {
    if (sharedVisual.value) {
        return [...visuals.value, sharedVisual.value];
    }

    return visuals.value;
});
const isLightboxOpen = ref(false);
const lightboxIndex = ref(0);

const openLightbox = (index: number): void => {
    lightboxIndex.value = index;
    isLightboxOpen.value = true;
};

const openSharedVisual = (): void => {
    openLightbox(visuals.value.length);
};
const isUnavailable = computed(() => isUnavailableMessage(props.message));
const hasBody = computed(() => filled(props.message.body));

const bodyText = computed((): string => props.message.body ?? '');
const isCardOnly = computed((): boolean => {
    if (blank(sharedPost.value)) {
        return false;
    }

    if (hasBody.value) {
        return false;
    }

    return blank(media.value);
});
const hasVisuals = computed(() => filled(visuals.value));
const showsMediaPending = computed((): boolean => {
    if (!props.message.has_pending_media) {
        return false;
    }

    return !hasVisuals.value;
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
const storyLine = computed((): StoryLine | null =>
    transform(story.value, (current) => STORY_LINES[current.type], null),
);
const storyLabelKey = computed((): string =>
    transform(storyLine.value, (line) => line.labelKey, ''),
);
const storyTestId = computed((): string =>
    transform(storyLine.value, (line) => line.testId, ''),
);
interface AttachmentElement {
    tag: 'a' | 'span';
    attrs: { href?: string; target?: string; rel?: string };
}

const attachmentElement = computed((): AttachmentElement => {
    if (!filled(attachmentUrl.value)) {
        return { tag: 'span', attrs: {} };
    }

    return {
        tag: 'a',
        attrs: {
            href: attachmentUrl.value,
            target: '_blank',
            rel: 'noopener noreferrer',
        },
    };
});
const sentByName = computed((): string | null => {
    if (!isOutbound.value) {
        return null;
    }

    return props.message.sent_by?.name ?? null;
});
const rowSpacingClass = computed((): string => {
    if (props.startsRun) {
        return 'mt-3';
    }

    return 'mt-0.5';
});
const bubbleRowClass = computed(() => ({
    'flex-row-reverse': isOutbound.value,
    'opacity-60': isSending.value,
}));
const metaClass = computed((): string => {
    if (isOutbound.value) {
        return 'items-end';
    }

    return 'items-start ps-10';
});
const showsAvatar = computed((): boolean => {
    if (isOutbound.value) {
        return false;
    }

    return props.endsRun;
});
const showsMeta = computed((): boolean => {
    if (STATUSES_WITH_META.includes(props.message.delivery_status)) {
        return true;
    }

    return props.endsRun;
});
const showsStoryLine = computed((): boolean => {
    if (isRemoved.value) {
        return false;
    }

    return filled(story.value);
});
const showsBubble = computed((): boolean => {
    if (isRemoved.value) {
        return true;
    }

    if (isUnavailable.value) {
        return true;
    }

    if (filled(sharedPost.value)) {
        return true;
    }

    if (filled(attachment.value)) {
        return true;
    }

    if (hasBody.value) {
        return true;
    }

    if (showsMediaPending.value) {
        return true;
    }

    return hasVisuals.value;
});
const columnClass = computed((): string => {
    if (isOutbound.value) {
        return 'items-end';
    }

    return 'items-start';
});
const reactionsClass = computed((): string => {
    if (isOutbound.value) {
        return 'me-2';
    }

    return 'ms-2';
});
const reactions = computed(() => {
    const counts = new Map<string, number>();

    for (const emoji of props.message.reactions) {
        counts.set(emoji, (counts.get(emoji) ?? 0) + 1);
    }

    return Array.from(counts, ([emoji, count]) => ({ emoji, count }));
});
const hasReactions = computed(() => filled(reactions.value));
const hasLightbox = computed(() => filled(lightboxItems.value));

type Translate = (key: string, replacements?: Record<string, string>) => string;

const attachmentLabel = (translate: Translate): string => {
    const title = attachment.value?.title;

    if (filled(title)) {
        return title;
    }

    return translate('inbox.direct_messages.content.open_attachment');
};

const failureReason = (translate: Translate): string => {
    if (filled(props.retryError)) {
        return props.retryError;
    }

    if (filled(props.message.delivery_error)) {
        return props.message.delivery_error;
    }

    return translate('inbox.direct_messages.failed', {
        network: networkLabel.value,
    });
};

const bubbleClass = computed(() => {
    if (isCardOnly.value) {
        return 'p-0';
    }

    if (isUnavailable.value) {
        return 'border border-dashed border-border-strong px-3 py-2 text-muted-foreground';
    }

    if (isOutbound.value) {
        return 'bg-primary-subtle px-3 py-2 text-foreground';
    }

    return 'bg-secondary px-3 py-2 text-foreground';
});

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

const showsReactionCount = (reaction: { count: number }): boolean =>
    reaction.count > 1;

const hideThumbnail = (): void => {
    hasThumbnailFailed.value = true;
};

const retryMessage = (): void => {
    emit('retry', props.message);
};
</script>

<template>
    <div
        class="flex min-w-0 flex-col"
        :class="rowSpacingClass"
        data-testid="inbox-direct-message-message"
        :data-direction="message.direction"
        :data-status="message.delivery_status"
        :data-message-id="message.id"
    >
        <div class="flex min-w-0 items-end gap-2" :class="bubbleRowClass">
            <ChannelAvatar
                v-if="showsAvatar"
                :platform="platform"
                :name="participantName"
                :src="avatarSrc(message.author.avatar_url)"
                :size="32"
                :badge="false"
                :reserve-space="false"
                ring="card"
                class="shrink-0"
                data-testid="inbox-direct-message-avatar"
            />
            <span
                v-else-if="!isOutbound"
                class="size-8 shrink-0"
                aria-hidden="true"
            />
            <div
                class="flex max-w-[70%] min-w-0 flex-col gap-1 max-md:max-w-[80%]"
                :class="columnClass"
            >
                <span
                    v-if="showsStoryLine"
                    class="flex flex-wrap items-center gap-x-2 gap-y-1 px-1 text-xs leading-4.5 text-muted-foreground"
                    :data-testid="storyTestId"
                >
                    <span class="flex items-center gap-1">
                        <IconHistory
                            v-if="isStoryReply"
                            class="size-3.5 shrink-0"
                        />
                        <IconAt v-else class="size-3.5 shrink-0" />
                        {{ $t(storyLabelKey) }}
                    </span>
                    <a
                        v-if="storyUrl"
                        :href="storyUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="text-primary-text hover:underline"
                        >{{ $t('inbox.direct_messages.content.view_story') }}</a
                    >
                </span>
                <div
                    v-if="showsBubble"
                    class="min-w-0 rounded-2xl text-sm wrap-anywhere whitespace-pre-line max-md:text-base max-md:leading-6"
                    :class="bubbleClass"
                    data-testid="inbox-direct-message-bubble"
                >
                    <span
                        v-if="isRemoved"
                        class="text-muted-foreground italic"
                        data-testid="inbox-direct-message-removed"
                        >{{ $t('inbox.direct_messages.removed') }}</span
                    >
                    <template v-else>
                        <span
                            v-if="isUnavailable"
                            class="flex flex-col whitespace-normal"
                            data-testid="inbox-direct-message-unavailable"
                        >
                            <span class="font-emphasis text-foreground">{{
                                $t(unavailableKeys.title)
                            }}</span>
                            <span class="text-sm text-muted-foreground">{{
                                $t(unavailableKeys.body)
                            }}</span>
                        </span>
                        <span
                            v-if="sharedPost"
                            class="flex w-60 max-w-full flex-col overflow-hidden rounded-2xl border border-border bg-card whitespace-normal"
                            :class="{
                                'mb-1': !isCardOnly,
                                'pb-2': hasSharedPostText,
                            }"
                            data-testid="inbox-direct-message-shared-post"
                            :data-share-kind="sharedPostKind"
                        >
                            <button
                                v-if="sharedVisual"
                                type="button"
                                :aria-label="$t('common.media_lightbox.open')"
                                class="relative block cursor-zoom-in bg-muted"
                                data-testid="inbox-direct-message-shared-post-thumbnail"
                                @click="openSharedVisual"
                            >
                                <video
                                    v-if="isVideoThumbnail"
                                    :src="sharedVisual.url"
                                    class="block max-h-96 w-full object-cover"
                                    muted
                                    playsinline
                                    preload="metadata"
                                    @error="hideThumbnail"
                                />
                                <img
                                    v-else
                                    :src="sharedVisual.url"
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
                                            $t(
                                                'inbox.direct_messages.content.shared_reel',
                                            )
                                        "
                                    />
                                </span>
                            </button>
                            <span
                                v-if="sharedPost.title"
                                class="line-clamp-2 px-3 pt-2 text-sm text-foreground"
                                >{{ sharedPost.title }}</span
                            >
                            <span
                                v-else-if="!sharedVisual"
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
                                {{
                                    $t('inbox.message.open_on', {
                                        network: networkLabel,
                                    })
                                }}
                            </a>
                        </span>
                        <component
                            :is="attachmentElement.tag"
                            v-if="attachment"
                            v-bind="attachmentElement.attrs"
                            class="flex items-center gap-1.5 text-primary-text hover:underline"
                            data-testid="inbox-direct-message-attachment"
                        >
                            <IconPaperclip class="size-4 shrink-0" />
                            {{ attachmentLabel($t) }}
                        </component>
                        <InboxLinkedText v-if="hasBody" :text="bodyText" />
                        <span
                            v-if="showsMediaPending"
                            class="mt-1 block size-40 animate-pulse rounded-lg bg-muted"
                            :class="{ 'pt-1': hasBody }"
                            role="status"
                            :aria-label="$t('common.loading')"
                            data-testid="inbox-direct-message-media-pending"
                        />
                        <span
                            v-if="hasVisuals"
                            class="mt-1 flex flex-wrap gap-2"
                            :class="{ 'pt-1': hasBody }"
                        >
                            <button
                                v-for="(item, index) in visuals"
                                :key="`${index}-${item.url}`"
                                type="button"
                                :aria-label="$t('common.media_lightbox.open')"
                                class="block size-40 cursor-zoom-in overflow-hidden rounded-lg bg-muted"
                                data-testid="inbox-direct-message-media"
                                @click="openLightbox(index)"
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
                </div>
            </div>
        </div>
        <div class="flex min-w-0 flex-col gap-1" :class="metaClass">
            <span
                v-if="hasReactions"
                class="-mt-2 flex items-center gap-1 rounded-full border border-border bg-card px-1.5 text-sm leading-6"
                :class="reactionsClass"
                data-testid="inbox-direct-message-reactions"
            >
                <span
                    v-for="reaction in reactions"
                    :key="reaction.emoji"
                    class="flex items-center gap-0.5"
                >
                    {{ reaction.emoji }}
                    <span
                        v-if="showsReactionCount(reaction)"
                        class="text-xs text-muted-foreground tabular-nums"
                        >{{ reaction.count }}</span
                    >
                </span>
            </span>
            <span
                v-if="showsMeta"
                class="mt-1 flex items-center gap-1 text-xs leading-4.5 text-muted-foreground"
                data-testid="inbox-direct-message-meta"
            >
                <IconLoader
                    v-if="isSending"
                    class="size-3.5 animate-spin"
                    :aria-label="$t('inbox.message.sending')"
                    data-testid="inbox-direct-message-sending"
                />
                <time
                    v-if="message.platform_created_at"
                    :datetime="message.platform_created_at"
                    data-testid="inbox-direct-message-time"
                    >{{ date.formatTime(message.platform_created_at) }}</time
                >
                <span v-if="sentByName"
                    >·
                    {{
                        $t('inbox.direct_messages.sent_by', {
                            name: sentByName,
                        })
                    }}</span
                >
            </span>
            <div
                v-if="isFailed"
                class="flex flex-wrap items-center gap-2 text-xs leading-4.5 text-destructive-text"
                data-testid="inbox-direct-message-failed"
            >
                <span data-testid="inbox-direct-message-failed-reason">{{
                    failureReason($t)
                }}</span>
                <Button
                    v-if="canRetry"
                    variant="outline"
                    size="sm"
                    :loading="retrying"
                    data-testid="inbox-direct-message-retry"
                    @click="retryMessage"
                >
                    {{ $t('inbox.message.try_again') }}
                </Button>
            </div>
        </div>
        <MediaLightbox
            v-if="hasLightbox"
            v-model:open="isLightboxOpen"
            :items="lightboxItems"
            :start-index="lightboxIndex"
        />
    </div>
</template>
