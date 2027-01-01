<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import {
    IconArrowsMaximize,
    IconCircleDashedPlus,
    IconCirclePlay,
    IconClockPause,
    IconExternalLink,
    IconGhost2,
    IconGripVertical,
    IconHourglass,
    IconListDetails,
    IconLoader2,
    IconMessageCircle,
    IconMessageCircleFilled,
    IconPencil,
    IconPlayerPlayFilled,
    IconRepeat,
    IconSend,
} from '@tabler/icons-vue';
import { type Component, computed, ref, watch } from 'vue';

import ChannelAvatar from '@/components/app/ChannelAvatar.vue';
import MediaLightbox from '@/components/app/media/MediaLightbox.vue';
import VideoStill from '@/components/app/media/VideoStill.vue';
import PostNotesPanel from '@/components/app/posts/editor/PostNotesPanel.vue';
import PostScheduleModeBadge from '@/components/app/posts/PostScheduleModeBadge.vue';
import AddToQueueButton from '@/components/app/publish/AddToQueueButton.vue';
import PostApprovalActions from '@/components/app/publish/PostApprovalActions.vue';
import PostCardLabels from '@/components/app/publish/PostCardLabels.vue';
import PostCardMenu from '@/components/app/publish/PostCardMenu.vue';
import PostCardThread from '@/components/app/publish/PostCardThread.vue';
import PostCoverWarningPopover from '@/components/app/publish/PostCoverWarningPopover.vue';
import PostDeletedOnNetworkPopover from '@/components/app/publish/PostDeletedOnNetworkPopover.vue';
import PostDetailsDialog from '@/components/app/publish/PostDetailsDialog.vue';
import PostFailurePopover from '@/components/app/publish/PostFailurePopover.vue';
import PostMetricsBand from '@/components/app/publish/PostMetricsBand.vue';
import PostPollResultsList from '@/components/app/publish/PostPollResultsList.vue';
import PostRecurrenceDialog from '@/components/app/publish/PostRecurrenceDialog.vue';
import PostRecurrenceSummary from '@/components/app/publish/PostRecurrenceSummary.vue';
import PostStatusBadge from '@/components/app/publish/PostStatusBadge.vue';
import PostWarningPopover from '@/components/app/publish/PostWarningPopover.vue';
import RetryPostButton from '@/components/app/publish/RetryPostButton.vue';
import PlatformLogo from '@/components/PlatformLogo.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { usePostCardMenuActions } from '@/composables/app/publish/usePostCardMenuActions';
import { useDisplayTimezone } from '@/composables/app/useDisplayTimezone';
import { useWorkspaceAbilities } from '@/composables/app/useWorkspaceAbilities';
import {
    getContentTypeBadgeKey,
    getPlatformLabel,
} from '@/composables/usePlatformLogo';
import date from '@/date';
import dayjs from '@/dayjs';
import { postPollResults } from '@/lib/app/poll';
import { postAttemptAt, postNoTimeKey, postOffersPublishNow } from '@/lib/app/postCard';
import { isDeletedOnNetwork, postPermalink } from '@/lib/app/postNetwork';
import { postThreadOf } from '@/lib/app/postThread';
import { compactPublicationMetrics } from '@/lib/app/publicationMetrics';
import { recurrenceRuleOf } from '@/lib/app/recurrence';
import { blank, filled } from '@/lib/helpers';
import { isImage, isVideo } from '@/lib/mediaType';
import { PostOrigin, PublishStatus, ScheduleMode } from '@/types/app/post';
import type {
    PostCard,
    PostCardMenuAction,
    PostCardMove,
    PublishTab,
} from '@/types/app/publish';
import { Platform } from '@/types/platform';
import { PostStatus } from '@/types/post-status';

const props = withDefaults(
    defineProps<{
        post: PostCard;
        tab: PublishTab;
        displayTimezone: string;
        canMoveToTop?: boolean;
        canMoveUp?: boolean;
        canMoveDown?: boolean;
        draggable?: boolean;
        gutterHandle?: boolean;
        movable?: boolean;
    }>(),
    {
        canMoveToTop: false,
        canMoveUp: false,
        canMoveDown: false,
        draggable: false,
        gutterHandle: false,
        movable: true,
    },
);

const emit = defineEmits<{
    move: [direction: PostCardMove];
    details: [open: boolean];
}>();

const MAX_THUMBNAILS = 4;

const page = usePage();
const { canCreatePost, canPublishDirectly } = useWorkspaceAbilities();
const { timezone, formatTime } = useDisplayTimezone(props.displayTimezone, []);

watch(
    () => props.displayTimezone,
    (value) => {
        timezone.value = value;
    },
);

const authUserId = computed(() => String(page.props.authUserId ?? ''));
const openPostNotesId = computed(
    () => (page.props.openPostNotesId as string | null | undefined) ?? null,
);
const highlightNoteId = computed(() =>
    openPostNotesId.value === props.post.id
        ? ((page.props.highlightNoteId as string | null | undefined) ?? null)
        : null,
);

const platform = computed(() => props.post.platform ?? null);
const account = computed(() => props.post.social_account ?? null);

const isPublishing = computed(
    () => props.post.status === PostStatus.Publishing,
);

const isInGoogleReview = computed(
    () =>
        isPublishing.value &&
        props.post.publish_status === PublishStatus.PendingReview,
);

/** How the post was timed: on Sent for every post (one imported from the network counts as custom), elsewhere only while it waits to go out. */
const scheduleMode = computed(() => {
    const imported = props.post.origin === PostOrigin.Network;

    if (props.tab === 'sent' && imported) {
        return ScheduleMode.Custom;
    }

    if (props.tab === 'sent') {
        return props.post.schedule_mode;
    }

    if (imported) {
        return null;
    }

    if (
        props.post.status === PostStatus.Scheduled ||
        props.post.status === PostStatus.PendingApproval
    ) {
        return props.post.schedule_mode;
    }

    return null;
});

const showNotes = computed(() => !isPublishing.value);
const notesOpen = ref(openPostNotesId.value === props.post.id);
const noteCount = ref(props.post.notes_count);

watch(
    () => props.post.notes_count,
    (count) => {
        noteCount.value = count;
    },
);

watch(openPostNotesId, (id) => {
    notesOpen.value = id === props.post.id;
});

/**
 * Opens or closes this post's notes: the page keeps one thread open (`?notes=`)
 * and reloads only its props, so opening another post's notes closes this one.
 */
const setNotesOpen = (open: boolean): void => {
    notesOpen.value = open;
    router.reload({
        data: {
            notes: open ? props.post.id : undefined,
            note: undefined,
        },
        only: ['openPostNotesId', 'highlightNoteId', 'postNotes'],
        reset: ['postNotes'],
        replace: true,
    });
};

const setNoteCount = (count: number): void => {
    noteCount.value = count;
};

const time = computed(() => {
    if (props.tab === 'sent') {
        return postAttemptAt(props.post);
    }

    return isPublishing.value
        ? (props.post.scheduled_at ?? props.post.updated_at)
        : props.post.scheduled_at;
});

const limitRetryAt = computed(() =>
    props.post.publish_status === PublishStatus.Retrying
        ? (props.post.retry_at ?? null)
        : null,
);

const isPending = computed(
    () => props.post.status === PostStatus.PendingApproval,
);

const noTimeKey = computed(() => postNoTimeKey(props.post));

const isEditable = computed(() => props.post.can_edit === true);

const canPublishNow = computed((): boolean => postOffersPublishNow(props.post, canPublishDirectly.value));

const timePassed = computed(
    () =>
        isPending.value &&
        props.post.schedule_mode !== ScheduleMode.Queue &&
        props.post.scheduled_at !== null &&
        dayjs(props.post.scheduled_at).isBefore(dayjs()),
);

const preview = computed(() => props.post.content?.trim() ?? '');

const visuals = computed(() =>
    (props.post.media ?? []).filter((item) => isImage(item) || isVideo(item)),
);

const thumbnails = computed(() => visuals.value.slice(0, MAX_THUMBNAILS));

const hiddenVisuals = computed(() =>
    Math.max(0, visuals.value.length - MAX_THUMBNAILS),
);

const lightboxOpen = ref(false);
const lightboxIndex = ref(0);

const openLightbox = (index: number): void => {
    lightboxIndex.value = index;
    lightboxOpen.value = true;
};

const CONTENT_TYPE_ICONS: Record<string, Component> = {
    instagram_story: IconCircleDashedPlus,
    facebook_story: IconCircleDashedPlus,
    instagram_reel: IconCirclePlay,
    facebook_reel: IconCirclePlay,
    threads_ghost_post: IconGhost2,
    x_poll: IconListDetails,
    mastodon_poll: IconListDetails,
    threads_poll: IconListDetails,
};

const contentTypeIcon = computed(
    () => CONTENT_TYPE_ICONS[props.post.content_type ?? ''] ?? null,
);

const contentTypeKey = computed(() =>
    platform.value
        ? getContentTypeBadgeKey(
              platform.value,
              props.post.content_type ?? null,
          )
        : null,
);

const deletedOnNetwork = computed(() => isDeletedOnNetwork(props.post));

/** Why YouTube did not apply this post's cover image, if it did not. */
const youTubeThumbnailWarning = computed(
    () => props.post.youtube_thumbnail_warning,
);

const permalink = computed(() => postPermalink(props.post));

const metricsDetail = computed(() => {
    const detail = props.post.metrics ?? null;

    return detail && detail.available ? detail : null;
});

const hasMetrics = computed(
    (): boolean =>
        filled(metricsDetail.value) &&
        filled(compactPublicationMetrics(metricsDetail.value)),
);

/** The publication's results (votes and metrics) show on the Sent tab only. */
const sentDetail = computed(() => {
    if (props.tab !== 'sent') {
        return null;
    }

    return metricsDetail.value;
});

/** The post's thread, each post with its own text, media and poll. */
const thread = computed(() => postThreadOf(props.post));

/** The post's polls in every tab, with no votes until X has been read for them. */
const polls = computed(() => postPollResults(props.post));

/** On the Approvals tab every card is a request, so the badge would say nothing. */
const showsApprovalBadge = computed(
    (): boolean => isPending.value && props.tab !== 'approvals',
);

const showStatus = computed(
    () =>
        !(props.tab === 'drafts' && props.post.status === PostStatus.Draft) &&
        props.post.status !== PostStatus.Scheduled &&
        props.post.status !== PostStatus.Published &&
        !isPending.value,
);

const hasFailure = computed(() => props.post.status === PostStatus.Failed);

const recurrence = computed(() =>
    props.post.status === PostStatus.Scheduled && props.post.scheduled_at
        ? recurrenceRuleOf(props.post)
        : null,
);

const {
    detailsOpen,
    recurrenceOpen,
    recurrenceTarget,
    recurrenceTimezone,
    openDetails,
    edit,
    publishNow,
    runPostAction,
    runMenuAction,
} = usePostCardMenuActions(() => props.post, {
    timezone: () => timezone.value,
});

watch(detailsOpen, (open) => emit('details', open));

const open = (): void => {
    if (isEditable.value) {
        edit();

        return;
    }

    openDetails();
};

const onMenuSelect = (action: PostCardMenuAction): void => {
    switch (action) {
        case 'move_top':
            emit('move', 'top');
            break;
        case 'move_up':
            emit('move', 'up');
            break;
        case 'move_down':
            emit('move', 'down');
            break;
        default:
            runMenuAction(action);
    }
};
</script>

<template>
    <div
        :data-testid="`post-card-${post.id}`"
        :data-post-id="post.id"
        class="group/post relative grid grid-cols-1 gap-y-2 md:grid-cols-[71px_minmax(0,1fr)] md:gap-x-8"
    >
        <div
            class="flex flex-wrap items-center gap-2 md:flex-col md:flex-nowrap md:items-start"
        >
            <span class="inline-flex items-center gap-1">
                <IconGripVertical
                    v-if="draggable"
                    class="size-4 cursor-grab text-muted-foreground"
                    :class="
                        gutterHandle
                            ? 'shrink-0 transition-opacity active:cursor-grabbing md:absolute md:top-0.5 md:left-[79px] md:opacity-0 md:group-focus-within/post:opacity-100 md:group-hover/post:opacity-100 md:in-data-dragging:opacity-100'
                            : 'md:-ms-5'
                    "
                    :data-testid="`post-drag-handle-${post.id}`"
                    aria-hidden="true"
                />
                <time
                    v-if="time"
                    class="text-sm font-medium text-foreground"
                    :datetime="time"
                    :data-testid="`post-time-${post.id}`"
                >
                    {{ formatTime(time) }}
                </time>
                <span
                    v-else
                    class="text-sm font-medium whitespace-nowrap text-muted-foreground"
                    data-single-line
                    :data-testid="`post-no-time-${post.id}`"
                >
                    {{ $t(noTimeKey) }}
                </span>
            </span>
            <PostStatusBadge
                v-if="showsApprovalBadge"
                status="pending_approval"
                :data-testid="`post-approval-badge-${post.id}`"
            />
            <span
                v-if="timePassed"
                class="text-xs text-destructive-text"
                :data-testid="`post-time-passed-${post.id}`"
            >
                {{ $t('posts.approvals.time_passed') }}
            </span>
            <span
                v-if="recurrence"
                class="inline-flex items-center gap-0.5 text-xs text-muted-foreground"
                :data-testid="`post-recurring-${post.id}`"
            >
                <IconRepeat class="size-3" />
                {{ $t('posts.recurrence.marker') }}
            </span>
            <PostScheduleModeBadge
                v-else-if="scheduleMode"
                :post-id="post.id"
                :mode="scheduleMode"
                plain
            />
            <PostDeletedOnNetworkPopover
                v-if="deletedOnNetwork"
                :post="post"
                :test-key="post.id"
            />
            <PostCoverWarningPopover
                v-if="youTubeThumbnailWarning"
                :warning="youTubeThumbnailWarning"
                :test-key="post.id"
            />
            <PostWarningPopover
                v-if="post.youtube_subtitles_warning"
                test-id="post-subtitles-warning"
                :test-key="post.id"
                :badge="$t('posts.publish.youtube_subtitles_warning.badge')"
                :title="$t('posts.publish.youtube_subtitles_warning.title')"
                :description="
                    $t('posts.publish.youtube_subtitles_warning.description')
                "
            />
            <PostWarningPopover
                v-if="post.instagram_comment_skipped"
                test-id="post-comment-warning"
                :test-key="post.id"
                :badge="$t('posts.publish.instagram_comment_warning.badge')"
                :title="$t('posts.publish.instagram_comment_warning.title')"
                :description="
                    $t('posts.publish.instagram_comment_warning.description')
                "
            />
            <PostWarningPopover
                v-if="post.facebook_cover_warning"
                test-id="post-facebook-cover-warning"
                :test-key="post.id"
                :badge="$t('posts.publish.facebook_cover_warning.badge')"
                :title="$t('posts.publish.facebook_cover_warning.title')"
                :description="
                    $t('posts.publish.facebook_cover_warning.description')
                "
            />
            <PostWarningPopover
                v-if="post.facebook_ai_label_warning"
                test-id="post-facebook-ai-label-warning"
                :test-key="post.id"
                :badge="$t('posts.publish.facebook_ai_label_warning.badge')"
                :title="$t('posts.publish.facebook_ai_label_warning.title')"
                :description="
                    $t('posts.publish.facebook_ai_label_warning.description')
                "
            />
            <PostFailurePopover
                v-if="showStatus && hasFailure"
                :post="post"
                :test-key="post.id"
                :attempted-at="time"
                :timezone="timezone"
            />
            <PostStatusBadge
                v-else-if="showStatus && !isPublishing"
                :status="post.status"
                :data-testid="`post-status-${post.id}`"
            />
        </div>

        <Collapsible :open="notesOpen" as-child @update:open="setNotesOpen">
            <article
                class="min-w-0 overflow-hidden rounded-xl border border-border-strong bg-card"
            >
                <p
                    v-if="recurrence && post.scheduled_at"
                    class="flex items-start gap-2 border-b border-border-strong bg-secondary px-4 py-2.5 text-sm text-foreground"
                    :data-testid="`post-recurrence-banner-${post.id}`"
                >
                    <IconRepeat class="mt-0.5 size-4 shrink-0" />
                    <PostRecurrenceSummary
                        :scheduled-at="post.scheduled_at"
                        :timezone="recurrenceTimezone"
                        :rule="recurrence"
                        :remaining="recurrence.times"
                        :origin-at="post.recurrence_origin_at"
                    />
                </p>
                <div
                    v-if="isPublishing"
                    class="relative flex flex-wrap items-center gap-x-3 gap-y-2 border-b border-border-strong bg-secondary px-4 py-2.5 text-sm text-foreground"
                    role="status"
                    :data-testid="`post-publishing-${post.id}`"
                >
                    <span
                        v-if="!isInGoogleReview"
                        class="absolute inset-x-0 -bottom-px h-0.5 overflow-hidden"
                        aria-hidden="true"
                        :data-testid="`post-publishing-progress-${post.id}`"
                    >
                        <span
                            class="motion-progress-sweep block h-full w-2/5 rounded-full bg-primary-strong"
                        />
                    </span>
                    <span
                        v-if="limitRetryAt"
                        class="inline-flex items-center gap-2"
                        :data-testid="`post-limit-retry-${post.id}`"
                    >
                        <IconClockPause
                            class="size-4 text-primary-strong"
                            aria-hidden="true"
                        />
                        {{
                            $t('posts.publish.retrying_at', {
                                time: formatTime(limitRetryAt),
                            })
                        }}
                    </span>
                    <span
                        v-else-if="isInGoogleReview"
                        class="inline-flex items-center gap-2"
                        :data-testid="`post-google-review-${post.id}`"
                    >
                        <IconHourglass
                            class="size-4 text-primary-strong"
                            aria-hidden="true"
                        />
                        {{ $t('posts.publish.in_google_review') }}
                    </span>
                    <span v-else class="inline-flex items-center gap-2">
                        <IconLoader2
                            class="size-4 animate-spin text-primary-strong"
                            aria-hidden="true"
                        />
                        {{
                            platform
                                ? $t('posts.publish.publishing_on', {
                                      network: getPlatformLabel(platform),
                                  })
                                : $t('posts.publish.publishing_badge')
                        }}
                    </span>
                </div>
                <div
                    class="relative flex gap-4 p-4 md:gap-6"
                    :class="{ 'opacity-70': isPublishing }"
                >
                    <div
                        :draggable="draggable ? 'false' : undefined"
                        class="flex min-w-0 flex-1 cursor-pointer flex-col gap-4 outline-none after:absolute after:inset-0 focus-visible:after:outline-2 focus-visible:after:outline-offset-[-2px] focus-visible:after:outline-ring"
                        :data-testid="`post-open-${post.id}`"
                        @click="open"
                    >
                        <div class="flex items-center gap-3">
                            <ChannelAvatar
                                :status="account?.status"
                                :account-id="account?.id"
                                v-if="platform"
                                :platform="platform"
                                :src="account?.avatar_url"
                                :verified="account?.verified_badge"
                                :name="
                                    account?.display_label ??
                                    getPlatformLabel(platform)
                                "
                                ring="card"
                                @dragstart="
                                    draggable
                                        ? $event.preventDefault()
                                        : undefined
                                "
                            />
                            <div class="min-w-0">
                                <p
                                    class="truncate text-sm leading-tight font-emphasis text-foreground"
                                >
                                    {{
                                        account?.display_label ??
                                        getPlatformLabel(platform ?? '')
                                    }}
                                </p>
                            </div>
                            <Badge
                                v-if="contentTypeKey"
                                variant="secondary"
                                class="ms-auto h-6 gap-1.5 px-2 [&>svg]:size-4"
                                :data-testid="`post-content-type-${post.id}`"
                            >
                                <component
                                    :is="contentTypeIcon"
                                    v-if="contentTypeIcon"
                                    class="shrink-0"
                                    aria-hidden="true"
                                    :data-testid="`post-content-type-icon-${post.id}`"
                                />
                                {{ $t(contentTypeKey) }}
                            </Badge>
                        </div>
                        <PostCardThread
                            v-if="filled(thread) && account"
                            :account="account"
                            :name="account.display_label"
                            :posts="thread"
                            :poll-test-id="`post-poll-${post.id}`"
                            :test-key="post.id"
                        />
                        <p
                            v-else
                            class="line-clamp-4 text-sm whitespace-pre-line text-foreground"
                            :class="{
                                'text-muted-foreground': !preview,
                            }"
                        >
                            {{ preview || $t('calendar.no_content') }}
                        </p>
                    </div>
                    <div
                        v-if="thumbnails.length && blank(thread)"
                        class="relative z-10 grid w-24 shrink-0 content-start gap-2"
                        :class="[
                            thumbnails.length > 1 ? 'grid-cols-2' : '',
                            'md:w-[180px]',
                        ]"
                    >
                        <button
                            v-for="(thumbnail, index) in thumbnails"
                            :key="thumbnail.url"
                            type="button"
                            :aria-label="$t('common.media_lightbox.open')"
                            :draggable="draggable ? 'false' : undefined"
                            class="group/thumbnail relative block aspect-square cursor-zoom-in overflow-hidden rounded-md border border-border-strong bg-secondary focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring"
                            :data-testid="`post-thumbnail-${post.id}-${index}`"
                            @click="openLightbox(index)"
                        >
                            <img
                                v-if="isImage(thumbnail)"
                                :draggable="draggable ? 'false' : undefined"
                                :src="thumbnail.url"
                                alt=""
                                class="size-full object-cover"
                                loading="lazy"
                            />
                            <template v-else>
                                <VideoStill
                                    :item="thumbnail"
                                    class="size-full object-cover"
                                    :data-testid="`post-thumbnail-video-${post.id}-${index}`"
                                />
                                <IconPlayerPlayFilled
                                    aria-hidden="true"
                                    class="absolute top-1/2 left-1/2 size-8 -translate-x-1/2 -translate-y-1/2 rounded-full bg-black/60 p-2 text-white transition-opacity group-hover/thumbnail:opacity-0"
                                />
                            </template>
                            <span
                                aria-hidden="true"
                                class="pointer-events-none absolute inset-0 flex items-center justify-center bg-black/0 transition-colors group-hover/thumbnail:bg-black/30"
                            >
                                <IconArrowsMaximize
                                    class="size-6 text-white opacity-0 drop-shadow transition-opacity group-hover/thumbnail:opacity-100"
                                    :data-testid="`post-thumbnail-expand-${post.id}-${index}`"
                                />
                            </span>
                        </button>
                        <button
                            v-if="hiddenVisuals > 0"
                            type="button"
                            :aria-label="$t('common.media_lightbox.open')"
                            class="absolute right-1.5 bottom-1.5 inline-flex size-6 cursor-zoom-in items-center justify-center rounded-full bg-foreground/60 text-xs font-medium text-background transition-colors hover:bg-foreground/80 focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring"
                            :data-testid="`post-thumbnail-more-${post.id}`"
                            @click="openLightbox(MAX_THUMBNAILS)"
                        >
                            +{{ hiddenVisuals }}
                        </button>
                    </div>

                    <MediaLightbox
                        v-model:open="lightboxOpen"
                        :items="visuals"
                        :start-index="lightboxIndex"
                    />
                </div>

                <PostCardLabels
                    v-if="!isPublishing"
                    class="-mt-1 px-4 pb-4"
                    :post-id="post.id"
                    :labels="post.labels ?? []"
                    :test-key="post.id"
                />

                <PostPollResultsList
                    v-if="blank(thread)"
                    :poll="polls.poll"
                    :thread-polls="polls.threadPolls"
                    :test-id="`post-poll-${post.id}`"
                />

                <PostMetricsBand
                    v-if="sentDetail && hasMetrics"
                    :detail="sentDetail"
                    :channel-id="account?.id ?? null"
                    :metrics-test-id="`post-metrics-${post.id}`"
                    :insights-test-id="`post-insights-${post.id}`"
                />

                <div
                    class="m-2 flex min-h-14 flex-wrap items-center justify-between gap-x-4 gap-y-2 rounded-xl bg-muted p-3 [&_[data-variant=ghost]:hover]:bg-secondary"
                    :data-testid="`post-footer-${post.id}`"
                >
                    <p
                        class="min-w-0 truncate text-sm text-foreground"
                        :class="{
                            'max-sm:hidden': post.origin === PostOrigin.Network,
                        }"
                    >
                        <TooltipProvider
                            v-if="
                                post.origin === PostOrigin.Network && platform
                            "
                            :delay-duration="200"
                        >
                            <Tooltip>
                                <TooltipTrigger as-child>
                                    <span
                                        class="inline-flex cursor-default items-center gap-1"
                                        :data-testid="`post-published-via-${post.id}`"
                                    >
                                        {{ $t('posts.publish.published_via') }}
                                        <PlatformLogo
                                            :size="18"
                                            :title="null"
                                            :platform="platform"
                                            :data-testid="`post-published-via-icon-${post.id}`"
                                        />
                                        <template
                                            v-if="platform !== Platform.X"
                                        >
                                            {{ getPlatformLabel(platform) }}
                                        </template>
                                    </span>
                                </TooltipTrigger>
                                <TooltipContent
                                    :data-testid="`post-published-via-tooltip-${post.id}`"
                                >
                                    {{
                                        $t(
                                            'posts.publish.published_directly_from',
                                            {
                                                network:
                                                    getPlatformLabel(platform),
                                            },
                                        )
                                    }}
                                </TooltipContent>
                            </Tooltip>
                        </TooltipProvider>
                        <span
                            v-else-if="post.user?.name"
                            :data-testid="`post-created-by-${post.id}`"
                            >{{
                                $t('posts.publish.created_by', {
                                    name: post.user.name,
                                    when: date.diffForHumans(post.created_at),
                                })
                            }}</span
                        >
                    </p>
                    <div
                        class="flex max-w-full shrink-0 flex-wrap items-center gap-1 max-sm:ms-auto"
                        :data-testid="`post-actions-${post.id}`"
                    >
                        <Tooltip v-if="showNotes">
                            <TooltipTrigger as-child>
                                <CollapsibleTrigger as-child>
                                    <Button
                                        variant="outline"
                                        class="data-[state=open]:bg-accent"
                                        :data-testid="`post-notes-trigger-${post.id}`"
                                    >
                                        <IconMessageCircleFilled
                                            v-if="noteCount > 0"
                                            class="size-4"
                                            :data-testid="`post-notes-filled-icon-${post.id}`"
                                        />
                                        <IconMessageCircle
                                            v-else
                                            class="size-4 text-muted-foreground"
                                            :data-testid="`post-notes-outline-icon-${post.id}`"
                                        />
                                        {{ $t('notes.title') }}
                                        <span
                                            v-if="noteCount > 0"
                                            class="flex h-4 min-w-4 items-center justify-center rounded-full bg-primary-selected px-1 text-[10px] leading-none font-medium text-primary-text tabular-nums"
                                            :data-testid="`post-notes-count-${post.id}`"
                                            >{{
                                                noteCount > 99
                                                    ? '99+'
                                                    : noteCount
                                            }}</span
                                        >
                                    </Button>
                                </CollapsibleTrigger>
                            </TooltipTrigger>
                            <TooltipContent
                                :data-testid="`post-notes-tooltip-${post.id}`"
                            >
                                {{
                                    notesOpen
                                        ? $t('notes.hide')
                                        : $t('notes.show')
                                }}
                            </TooltipContent>
                        </Tooltip>
                        <PostApprovalActions
                            v-if="isPending"
                            :post="post"
                            :test-key="post.id"
                        />
                        <RetryPostButton :post="post" :test-key="post.id" />
                        <AddToQueueButton
                            v-if="canCreatePost && tab === 'drafts' && account"
                            :post="post"
                            :account="account"
                        />
                        <Tooltip v-if="permalink && platform">
                            <TooltipTrigger as-child>
                                <Button
                                    as="a"
                                    :href="permalink"
                                    target="_blank"
                                    rel="noopener noreferrer"
                                    variant="outline"
                                    :data-testid="`post-view-${post.id}`"
                                >
                                    <IconExternalLink class="size-4" />
                                    {{ $t('posts.publish.actions.view_post') }}
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent
                                :data-testid="`post-view-tooltip-${post.id}`"
                            >
                                {{
                                    $t(
                                        'posts.publish.actions.open_on_network',
                                        {
                                            network: getPlatformLabel(platform),
                                        },
                                    )
                                }}
                            </TooltipContent>
                        </Tooltip>
                        <Button
                            v-if="canPublishNow"
                            variant="outline"
                            :data-testid="`post-publish-now-${post.id}`"
                            @click="publishNow"
                        >
                            <IconSend class="size-4" />
                            {{ $t('posts.publish.actions.publish_now') }}
                        </Button>
                        <Tooltip v-if="canCreatePost && isEditable">
                            <TooltipTrigger as-child>
                                <Button
                                    variant="outline"
                                    size="icon"
                                    :aria-label="
                                        $t('posts.publish.actions.edit')
                                    "
                                    :data-testid="`post-edit-${post.id}`"
                                    @click="edit()"
                                >
                                    <IconPencil class="size-4" />
                                </Button>
                            </TooltipTrigger>
                            <TooltipContent>
                                {{ $t('posts.publish.actions.edit') }}
                            </TooltipContent>
                        </Tooltip>
                        <PostCardMenu
                            v-if="canCreatePost && !isPublishing"
                            :post="post"
                            :test-key="post.id"
                            :can-move-to-top="canMoveToTop"
                            :can-move-up="canMoveUp"
                            :can-move-down="canMoveDown"
                            :movable="movable"
                            @select="onMenuSelect"
                        />
                        <PostDetailsDialog
                            v-if="canCreatePost"
                            v-model:open="detailsOpen"
                            :post="post"
                            :test-key="post.id"
                            :timezone="timezone"
                            @select="runPostAction"
                            @edit="edit"
                        />
                        <PostRecurrenceDialog
                            v-if="canCreatePost"
                            v-model:open="recurrenceOpen"
                            :post="recurrenceTarget"
                            :test-key="post.id"
                            :timezone="recurrenceTimezone"
                        />
                    </div>
                </div>
                <CollapsibleContent
                    v-if="showNotes"
                    class="overflow-hidden data-[state=closed]:animate-collapsible-up data-[state=open]:animate-collapsible-down motion-reduce:animate-none"
                    :data-testid="`post-notes-section-${post.id}`"
                >
                    <PostNotesPanel
                        class="px-4 pt-2 pb-4"
                        :post-id="post.id"
                        :current-user-id="authUserId"
                        :highlight-note-id="highlightNoteId"
                        :aria-label="$t('notes.title')"
                        @count="setNoteCount"
                    />
                </CollapsibleContent>
            </article>
        </Collapsible>
    </div>
</template>
