<script setup lang="ts">
import { IconExternalLink, IconPlayerPlayFilled } from '@tabler/icons-vue';
import { computed, ref } from 'vue';

import ChannelAvatar from '@/components/app/ChannelAvatar.vue';
import InboxCardFooter from '@/components/app/inbox/InboxCardFooter.vue';
import InboxNetworkVia from '@/components/app/inbox/InboxNetworkVia.vue';
import InboxPostDetails from '@/components/app/inbox/InboxPostDetails.vue';
import InboxTooltip from '@/components/app/inbox/InboxTooltip.vue';
import MediaLightbox from '@/components/app/media/MediaLightbox.vue';
import PlatformLogo from '@/components/PlatformLogo.vue';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useAvatarFallback } from '@/composables/app/inbox/useAvatarFallback';
import { getPlatformLabel } from '@/composables/usePlatformLogo';
import date from '@/date';
import {
    conversationVisuals,
    extraVisualCount,
    isImageOrVideo,
    postVisuals as visualsOfPost,
} from '@/lib/app/inbox/visuals';
import { safeHref } from '@/lib/app/safeHref';
import { videoFrameUrl } from '@/lib/app/videoFrame';
import { filled } from '@/lib/helpers';
import { isImage } from '@/lib/mediaType';
import { channelName } from '@/types/app/channel';
import {
    InboxConversationKind,
    InboxOrigin,
    type InboxPostConversation,
} from '@/types/app/inbox';

const props = defineProps<{
    conversation: InboxPostConversation;
    nested?: boolean;
}>();

const thumbnail = computed((): string | null => {
    const first = props.conversation.subject.media?.[0];

    if (!filled(first)) {
        return null;
    }

    if (filled(first.thumbnail_url)) {
        return first.thumbnail_url;
    }

    return first.url;
});

const { avatarSrc } = useAvatarFallback();

const platform = computed(() => props.conversation.channel.platform);

const subjectUrl = computed(() => safeHref(props.conversation.subject.url));

const networkLabel = computed(() => getPlatformLabel(platform.value));

const channelDisplayName = computed((): string =>
    channelName(props.conversation.channel),
);

const post = computed(() => props.conversation.post);

const createdBy = computed((): { name: string; at: string } | null => {
    if (post.value?.origin !== InboxOrigin.TryPost) {
        return null;
    }

    const { created_by: name, created_at: at } = post.value;

    if (!filled(name)) {
        return null;
    }

    if (!filled(at)) {
        return null;
    }

    return { name, at };
});

const postVisuals = computed(() => visualsOfPost(props.conversation));

const postVisual = computed(() => postVisuals.value[0] ?? null);

const hiddenVisuals = computed(() => extraVisualCount(postVisuals.value));

const hasHiddenVisuals = computed(() => hiddenVisuals.value > 0);

const lightboxVisuals = computed(() =>
    conversationVisuals(props.conversation)
        .filter(isImageOrVideo)
        .map(({ url, type }) => ({ url, type: type ?? undefined })),
);

const hasLightboxVisuals = computed(() => filled(lightboxVisuals.value));

const isReview = computed(
    () => props.conversation.kind === InboxConversationKind.Review,
);

const linkedAttribute = computed((): string => String(filled(post.value)));

const openDetailsTestId = computed((): string | undefined => {
    if (post.value) {
        return 'inbox-subject-open-details';
    }

    return undefined;
});

const isLightboxOpen = ref(false);

const openLightbox = (): void => {
    isLightboxOpen.value = true;
};

const detailsOpen = ref(false);
const isLoadingDetails = ref(false);

const openDetails = (): void => {
    if (post.value) {
        detailsOpen.value = true;
    }
};

const nestedRole = computed((): string | undefined => {
    if (post.value) {
        return 'button';
    }

    return undefined;
});

const nestedTabindex = computed((): number | undefined => {
    if (post.value) {
        return 0;
    }

    return undefined;
});

const openNestedDetails = (event: Event): void => {
    if (post.value) {
        event.stopPropagation();
        detailsOpen.value = true;
    }
};

const nestedThumbnail = computed((): string | null => {
    const visual = postVisual.value;

    if (!filled(visual)) {
        return thumbnail.value;
    }

    if (!isImage(visual)) {
        return thumbnail.value;
    }

    return visual.url;
});

const setLoadingDetails = (isLoading: boolean): void => {
    isLoadingDetails.value = isLoading;
};
</script>

<template>
    <div
        v-if="isReview"
        class="flex min-w-0 items-center gap-2 rounded-lg bg-muted p-2 leading-4.5"
        data-testid="inbox-subject-review"
    >
        <PlatformLogo :platform="platform" :size="16" class="rounded-md" />
        <span
            class="truncate text-xs leading-4.5 font-medium text-muted-foreground"
            >{{ channelDisplayName }}</span
        >
        <span
            v-if="conversation.subject.published_at"
            class="shrink-0 text-xs leading-4.5 font-medium text-muted-foreground"
            >{{
                date.formatMonthDayTime(conversation.subject.published_at)
            }}</span
        >
        <InboxTooltip
            v-if="subjectUrl"
            :label="
                $t('inbox.conversation.open_post', { network: networkLabel })
            "
        >
            <a
                :href="subjectUrl"
                target="_blank"
                rel="noopener noreferrer"
                class="ms-auto inline-flex size-4.5 shrink-0 items-center justify-center rounded-md text-muted-foreground transition-control hover:bg-accent hover:text-foreground"
                :aria-label="
                    $t('inbox.conversation.open_post', {
                        network: networkLabel,
                    })
                "
                data-testid="inbox-subject-link"
                @click.stop
            >
                <IconExternalLink class="size-3.5" />
            </a>
        </InboxTooltip>
    </div>
    <div
        v-else-if="nested"
        class="flex min-w-0 gap-3 rounded-lg bg-muted p-3 outline-none focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring"
        :class="{ 'cursor-pointer': post }"
        :role="nestedRole"
        :tabindex="nestedTabindex"
        :aria-busy="isLoadingDetails"
        :data-linked="linkedAttribute"
        data-testid="inbox-subject-card"
        @click="openNestedDetails"
        @keydown.enter.self.prevent="openNestedDetails"
        @keydown.space.self.prevent="openNestedDetails"
    >
        <div class="min-w-0 flex-1">
            <div class="flex min-h-4.5 min-w-0 items-center gap-2">
                <PlatformLogo
                    :platform="platform"
                    :size="16"
                    class="rounded-md"
                />
                <span
                    class="truncate text-xs leading-4.5 font-medium text-muted-foreground"
                    >{{ channelDisplayName }}</span
                >
                <span
                    v-if="conversation.subject.published_at"
                    class="shrink-0 text-xs leading-4.5 text-muted-foreground"
                    >{{
                        date.formatMonthDayTime(
                            conversation.subject.published_at,
                        )
                    }}</span
                >
                <InboxTooltip
                    v-if="subjectUrl"
                    :label="
                        $t('inbox.conversation.open_post', {
                            network: networkLabel,
                        })
                    "
                >
                    <a
                        :href="subjectUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="ms-auto inline-flex size-6 shrink-0 items-center justify-center rounded-md text-muted-foreground transition-control hover:bg-secondary hover:text-foreground"
                        :aria-label="
                            $t('inbox.conversation.open_post', {
                                network: networkLabel,
                            })
                        "
                        data-testid="inbox-subject-link"
                        @click.stop
                    >
                        <IconExternalLink class="size-4" />
                    </a>
                </InboxTooltip>
            </div>
            <p
                class="mt-1.5 line-clamp-2 text-sm leading-5 wrap-anywhere text-foreground"
            >
                {{ conversation.subject.text }}
            </p>
        </div>
        <div
            v-if="isLoadingDetails"
            class="flex size-12 shrink-0 items-center justify-center"
            data-testid="inbox-subject-details-loading"
        >
            <Spinner class="text-muted-foreground" />
        </div>
        <img
            v-else-if="nestedThumbnail"
            :src="nestedThumbnail"
            alt=""
            class="size-12 shrink-0 rounded-md border border-border-strong object-cover"
            loading="lazy"
        />
        <InboxPostDetails
            v-if="post"
            v-model:open="detailsOpen"
            :post-id="post.id"
            @loading="setLoadingDetails"
        />
    </div>
    <article
        v-else
        class="min-w-0 overflow-hidden rounded-xl border border-border-strong bg-card"
        :data-linked="linkedAttribute"
        data-testid="inbox-subject-card"
    >
        <div
            class="flex min-w-0 gap-4 px-4 pt-4 pb-2"
            :class="{ 'cursor-pointer': post }"
            :data-testid="openDetailsTestId"
            @click="openDetails"
        >
            <div class="min-w-0 flex-1">
                <div class="flex min-w-0 items-center gap-2">
                    <ChannelAvatar
                        :platform="platform"
                        :name="channelDisplayName"
                        :src="avatarSrc(conversation.channel.avatar_url)"
                        :size="32"
                        :reserve-space="false"
                        ring="card"
                    />
                    <div class="flex min-w-0 flex-col">
                        <span
                            class="truncate text-sm font-emphasis text-foreground"
                            data-testid="inbox-subject-channel"
                            >{{ channelDisplayName }}</span
                        >
                        <time
                            v-if="conversation.subject.published_at"
                            class="truncate text-xs text-muted-foreground"
                            :datetime="conversation.subject.published_at"
                            >{{
                                date.formatMonthDayTime(
                                    conversation.subject.published_at,
                                )
                            }}</time
                        >
                    </div>
                </div>
                <p
                    class="mt-3 line-clamp-3 text-sm wrap-anywhere whitespace-pre-line text-foreground max-md:text-base max-md:leading-6"
                    data-testid="inbox-subject-text"
                >
                    {{ conversation.subject.text }}
                </p>
            </div>
            <button
                v-if="postVisual"
                type="button"
                class="relative size-20 shrink-0 cursor-zoom-in overflow-hidden rounded-md border border-border-strong bg-secondary md:size-24"
                :aria-label="$t('common.media_lightbox.open')"
                data-testid="inbox-subject-post-media"
                @click.stop="openLightbox"
            >
                <img
                    v-if="isImage(postVisual)"
                    :src="postVisual.url"
                    alt=""
                    class="size-full object-cover"
                    loading="lazy"
                />
                <template v-else>
                    <video
                        :src="videoFrameUrl(postVisual)"
                        class="size-full object-cover"
                        muted
                        playsinline
                        preload="metadata"
                    />
                    <IconPlayerPlayFilled
                        aria-hidden="true"
                        class="absolute top-1/2 left-1/2 size-7 -translate-x-1/2 -translate-y-1/2 rounded-full bg-black/60 p-1.5 text-white"
                    />
                </template>
                <span
                    v-if="hasHiddenVisuals"
                    class="absolute end-1 bottom-1 inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-black/60 px-1 text-xs font-medium text-white"
                    >+{{ hiddenVisuals }}</span
                >
            </button>
            <button
                v-else-if="thumbnail"
                type="button"
                class="size-20 shrink-0 cursor-zoom-in overflow-hidden rounded-md border border-border-strong md:size-24"
                :aria-label="$t('common.media_lightbox.open')"
                :disabled="!hasLightboxVisuals"
                data-testid="inbox-subject-thumbnail"
                @click.stop="openLightbox"
            >
                <img
                    :src="thumbnail"
                    alt=""
                    class="size-full object-cover"
                    loading="lazy"
                />
            </button>
        </div>
        <InboxCardFooter data-testid="inbox-subject-footer">
            <template #meta>
                <span
                    v-if="createdBy"
                    class="truncate"
                    data-testid="inbox-subject-created-by"
                    >{{
                        $t('posts.publish.created_by', {
                            name: createdBy.name,
                            when: date.diffForHumans(createdBy.at),
                        })
                    }}</span
                >
                <template v-else>
                    <InboxTooltip
                        v-if="post"
                        :label="
                            $t('posts.publish.published_directly_from', {
                                network: networkLabel,
                            })
                        "
                    >
                        <span
                            class="inline-flex min-w-0 cursor-default"
                            tabindex="0"
                            data-testid="inbox-subject-published-via"
                        >
                            <InboxNetworkVia
                                :label="$t('posts.publish.published_via')"
                                :platform="platform"
                            />
                        </span>
                    </InboxTooltip>
                    <InboxNetworkVia
                        v-else
                        :label="$t('posts.publish.published_via')"
                        :platform="platform"
                        data-testid="inbox-subject-published-via"
                    />
                </template>
            </template>
            <Button
                v-if="post"
                variant="outline"
                :loading="isLoadingDetails"
                data-testid="inbox-subject-details"
                @click="openDetails"
            >
                {{ $t('posts.show.title') }}
            </Button>
            <InboxTooltip
                v-else-if="subjectUrl"
                :label="
                    $t('posts.publish.actions.open_on_network', {
                        network: networkLabel,
                    })
                "
            >
                <Button
                    as="a"
                    :href="subjectUrl"
                    target="_blank"
                    rel="noopener noreferrer"
                    variant="outline"
                    data-testid="inbox-subject-link"
                >
                    <IconExternalLink class="size-4" />
                    {{ $t('posts.publish.actions.view_post') }}
                </Button>
            </InboxTooltip>
        </InboxCardFooter>
        <MediaLightbox
            v-if="hasLightboxVisuals"
            v-model:open="isLightboxOpen"
            :items="lightboxVisuals"
        />
        <InboxPostDetails
            v-if="post"
            v-model:open="detailsOpen"
            :post-id="post.id"
            @loading="setLoadingDetails"
        />
    </article>
</template>
