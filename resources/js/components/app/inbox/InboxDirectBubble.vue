<script setup lang="ts">
import { computed, ref, watch } from 'vue';

import ChannelAvatar from '@/components/app/ChannelAvatar.vue';
import InboxDirectAttachment from '@/components/app/inbox/InboxDirectAttachment.vue';
import InboxDirectMediaGrid from '@/components/app/inbox/InboxDirectMediaGrid.vue';
import InboxDirectMessageFailure from '@/components/app/inbox/InboxDirectMessageFailure.vue';
import InboxDirectMessageMeta from '@/components/app/inbox/InboxDirectMessageMeta.vue';
import InboxDirectReactions from '@/components/app/inbox/InboxDirectReactions.vue';
import InboxDirectSharedPost from '@/components/app/inbox/InboxDirectSharedPost.vue';
import InboxDirectStoryLine from '@/components/app/inbox/InboxDirectStoryLine.vue';
import InboxLinkedText from '@/components/app/inbox/InboxLinkedText.vue';
import MediaLightbox from '@/components/app/media/MediaLightbox.vue';
import { useAvatarFallback } from '@/composables/app/inbox/useAvatarFallback';
import {
    attachmentContent,
    isUnavailableMessage,
    sharedPostContent,
    sharedPostVisual,
    storyContent,
    unavailableMessageKeys,
} from '@/lib/app/inbox/directMessages';
import { isOutbound as isOutboundMessage } from '@/lib/app/inbox/threads';
import { isImageOrVideo } from '@/lib/app/inbox/visuals';
import { blank, filled } from '@/lib/helpers';
import {
    InboxDeliveryStatus,
    type InboxDirectMessage,
    type InboxMediaItem,
    type InboxStoryContent,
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

const { avatarSrc } = useAvatarFallback();

const isOutbound = computed(() => isOutboundMessage(props.message));
const isSending = computed(
    () => props.message.delivery_status === InboxDeliveryStatus.Sending,
);
const isFailed = computed(
    () => props.message.delivery_status === InboxDeliveryStatus.Failed,
);
const isRemoved = computed(() => filled(props.message.removed_at));
const media = computed(() => props.message.media ?? []);
const unavailableKeys = computed(() => unavailableMessageKeys(props.platform));
const sharedPost = computed(() => sharedPostContent(props.message.content));
const attachment = computed(() => attachmentContent(props.message.content));
const visuals = computed(() => media.value.filter(isImageOrVideo));
const hasThumbnailFailed = ref(false);
const sharedThumbnail = computed(() => sharedPostVisual(sharedPost.value));

const sharedThumbnailUrl = computed((): string | null => {
    if (!filled(sharedThumbnail.value)) {
        return null;
    }

    return sharedThumbnail.value.url;
});

watch(sharedThumbnailUrl, () => {
    hasThumbnailFailed.value = false;
});

const sharedVisual = computed((): InboxMediaItem | null => {
    if (hasThumbnailFailed.value) {
        return null;
    }

    return sharedThumbnail.value;
});

const shownStory = computed((): InboxStoryContent | null => {
    if (isRemoved.value) {
        return null;
    }

    return storyContent(props.message.content);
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
const hasReactions = computed(() => filled(props.message.reactions));
const hasLightbox = computed(() => filled(lightboxItems.value));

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

const hideThumbnail = (): void => {
    hasThumbnailFailed.value = true;
};

const retryMessage = (message: InboxDirectMessage): void => {
    emit('retry', message);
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
                <InboxDirectStoryLine v-if="shownStory" :story="shownStory" />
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
                        <InboxDirectSharedPost
                            v-if="sharedPost"
                            :post="sharedPost"
                            :visual="sharedVisual"
                            :platform="platform"
                            :card-only="isCardOnly"
                            @open="openSharedVisual"
                            @thumbnail-error="hideThumbnail"
                        />
                        <InboxDirectAttachment
                            v-if="attachment"
                            :attachment="attachment"
                        />
                        <InboxLinkedText v-if="hasBody" :text="bodyText" />
                        <span
                            v-if="showsMediaPending"
                            class="mt-1 block size-40 animate-pulse rounded-lg bg-muted"
                            :class="{ 'pt-1': hasBody }"
                            role="status"
                            :aria-label="$t('common.loading')"
                            data-testid="inbox-direct-message-media-pending"
                        />
                        <InboxDirectMediaGrid
                            v-if="hasVisuals"
                            :visuals="visuals"
                            :has-body="hasBody"
                            @open="openLightbox"
                        />
                    </template>
                </div>
            </div>
        </div>
        <div class="flex min-w-0 flex-col gap-1" :class="metaClass">
            <InboxDirectReactions
                v-if="hasReactions"
                :reactions="message.reactions"
                :outbound="isOutbound"
            />
            <InboxDirectMessageMeta v-if="showsMeta" :message="message" />
            <InboxDirectMessageFailure
                v-if="isFailed"
                :message="message"
                :platform="platform"
                :can-retry="canRetry"
                :retrying="retrying"
                :retry-error="retryError"
                @retry="retryMessage"
            />
        </div>
        <MediaLightbox
            v-if="hasLightbox"
            v-model:open="isLightboxOpen"
            :items="lightboxItems"
            :start-index="lightboxIndex"
        />
    </div>
</template>
