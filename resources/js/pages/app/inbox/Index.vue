<script setup lang="ts">
import { Deferred, Head, router, usePage } from '@inertiajs/vue3';
import { IconMessages } from '@tabler/icons-vue';
import { useMediaQuery } from '@vueuse/core';
import { computed, onMounted, ref, useTemplateRef, watch } from 'vue';

import InboxBulkResolveMenu from '@/components/app/inbox/InboxBulkResolveMenu.vue';
import InboxConversation from '@/components/app/inbox/InboxConversation.vue';
import InboxDirectList from '@/components/app/inbox/InboxDirectList.vue';
import InboxDirectMessageConversation from '@/components/app/inbox/InboxDirectMessageConversation.vue';
import InboxEmptyState from '@/components/app/inbox/InboxEmptyState.vue';
import InboxFeed from '@/components/app/inbox/InboxFeed.vue';
import InboxFilters from '@/components/app/inbox/InboxFilters.vue';
import InboxHeader from '@/components/app/inbox/InboxHeader.vue';
import InboxListeningState from '@/components/app/inbox/InboxListeningState.vue';
import InboxMentionsAvailability from '@/components/app/inbox/InboxMentionsAvailability.vue';
import InboxNotices from '@/components/app/inbox/InboxNotices.vue';
import InboxPostList from '@/components/app/inbox/InboxPostList.vue';
import InboxPostNavigator from '@/components/app/inbox/InboxPostNavigator.vue';
import InboxScoreBadge from '@/components/app/inbox/InboxScoreBadge.vue';
import HeaderTitle from '@/components/HeaderTitle.vue';
import { Skeleton } from '@/components/ui/skeleton';
import { useInboxRealtime } from '@/composables/app/inbox/useInboxRealtime';
import { useInboxSyncErrors } from '@/composables/app/inbox/useInboxSyncErrors';
import AppLayout from '@/layouts/AppLayout.vue';
import { channelShowsInTab, syncErrorInTab } from '@/lib/app/inbox/channels';
import {
    commentsView,
    conversationUrl,
    DEFAULT_INBOX_FILTERS,
    postCardKey,
    inboxPostUrl,
    inboxViewUrl,
    isDirectConversation,
    isInboxFiltered,
    isPostConversation,
    isSamePostCard,
    rememberCommentsView,
    rememberedPosts,
    rememberPosts,
} from '@/lib/app/inbox/filters';
import { applyInboxFilters } from '@/lib/app/inbox/reload';
import { byCreatedAt } from '@/lib/app/inbox/threads';
import { blank, filled } from '@/lib/helpers';
import type {
    InboxChannel,
    InboxChannelNotice,
    InboxFilters as InboxFiltersData,
    InboxMessage,
    InboxPageProps,
    InboxListedConversation,
    InboxPostConversation,
    InboxDirectConversation,
    InboxDirectMessage,
    InboxFeedMode,
    InboxPostsFilter,
    InboxScored,
    InboxView,
} from '@/types/app/inbox';
import type { PlatformValue } from '@/types/platform';

const props = defineProps<InboxPageProps>();

const conversationColumn = useTemplateRef<HTMLElement>('conversationColumn');

const isPostView = computed(() => props.view === 'post');

const isMentionsTab = computed(() => props.filters.tab === 'mentions');

const isMessagesView = computed(() => props.view === 'messages');

/** By post and List only exist for comments. */
const showsViewToggle = computed((): boolean => {
    if (isMentionsTab.value || isMessagesView.value) {
        return false;
    }

    return !isReviewOnlyScope.value;
});

const showsMentionsAvailability = computed((): boolean => {
    if (!isMentionsTab.value) {
        return false;
    }

    return !props.inboxChannels.some((channel) => filled(channel.mentions));
});

const isFiltered = computed(() => isInboxFiltered(props.filters));

/** The score shows only once there is one: an unscored window shows nothing. */
const scoredInboxScore = computed((): InboxScored | null => {
    if (!props.inboxScore || props.inboxScore.score === null) {
        return null;
    }

    return props.inboxScore;
});

/** The channels the filters keep: the picked ones, or every channel when none is picked. */
const channelsInScope = (channelIds: string[]): InboxChannel[] => {
    if (blank(channelIds)) {
        return props.inboxChannels;
    }

    return props.inboxChannels.filter((channel) =>
        channelIds.includes(channel.id),
    );
};

const canSync = (channel: InboxChannel): boolean => {
    if (!channel.has_inbox_comment_access) {
        return false;
    }

    return channel.is_connected;
};

const channelsWithoutInboxAccess = computed(() =>
    props.inboxChannels.filter((channel) => {
        if (canSync(channel)) {
            return false;
        }

        return channelShowsInTab(channel, props.filters.tab);
    }),
);

const syncErrors = useInboxSyncErrors();

const channelsWithSyncError = computed(() =>
    props.inboxChannels.flatMap((channel) => {
        if (!canSync(channel)) {
            return [];
        }

        const error = syncErrorInTab(channel, props.filters.tab);

        if (!error || syncErrors.isDismissed(channel, error)) {
            return [];
        }

        return [{ channel, error }];
    }),
);

const channelsWithoutMentionAccess = computed((): InboxChannel[] => {
    if (!isMentionsTab.value) {
        return [];
    }

    return props.inboxChannels.filter((channel) => {
        if (!filled(channel.mentions) || !canSync(channel)) {
            return false;
        }

        return !channel.mentions.has_access;
    });
});

const channelsWithoutMessageAccess = computed((): InboxChannel[] => {
    if (!isMessagesView.value) {
        return [];
    }

    return props.inboxChannels.filter((channel) => {
        if (!filled(channel.direct_messages) || !canSync(channel)) {
            return false;
        }

        return !channel.direct_messages.has_access;
    });
});

const reconnectNotices = computed((): InboxChannelNotice[] => [
    ...channelsWithoutInboxAccess.value.map((channel) => ({
        type: 'reconnect' as const,
        channel,
        reason: props.filters.tab,
    })),
    ...channelsWithoutMentionAccess.value.map((channel) => ({
        type: 'reconnect' as const,
        channel,
        reason: 'mentions' as const,
    })),
    ...channelsWithoutMessageAccess.value.map((channel) => ({
        type: 'reconnect' as const,
        channel,
        reason: 'message_access' as const,
    })),
]);

/** One notice per channel: reconnecting also fixes its sync, so a channel asked to reconnect shows no sync error next to it. */
const channelNotices = computed((): InboxChannelNotice[] => {
    const reconnectingIds = reconnectNotices.value.map(
        (notice) => notice.channel.id,
    );

    const syncErrorNotices = channelsWithSyncError.value
        .filter(({ channel }) => !reconnectingIds.includes(channel.id))
        .map(({ channel, error }) => ({
            type: 'sync_error' as const,
            channel,
            error,
        }));

    return [...reconnectNotices.value, ...syncErrorNotices];
});

const hasBanners = computed((): boolean => filled(channelNotices.value));

const directMessageList = computed(() => props.directMessages?.data ?? []);

const showsConversationOnMobile = ref(props.isConversationOpened);

const showConversationList = (): void => {
    showsConversationOnMobile.value = false;
};

const conversationChannel = computed(
    () =>
        props.inboxChannels.find(
            (channel) => channel.id === props.conversation?.channel.id,
        ) ?? null,
);

const newerMessage = <T extends InboxMessage>(
    newest: T | null,
    message: T,
): T => {
    if (!newest) {
        return message;
    }

    if (byCreatedAt(message, newest) > 0) {
        return message;
    }

    return newest;
};

/** The newest direct message loaded, which an open conversation's card previews. */
const newestDirectMessage = computed(() =>
    directMessageList.value.reduce<InboxDirectMessage | null>(
        newerMessage,
        null,
    ),
);

/**
 * The open post or conversation is read again after every action, so its card
 * takes those numbers at once, before its own row is read again.
 */
const openLastMessage = (
    item: InboxDirectConversation,
): InboxDirectMessage | null | undefined => {
    if (newestDirectMessage.value) {
        return newestDirectMessage.value;
    }

    return item.last_message;
};

const withOpenConversationCounts = (
    item: InboxListedConversation,
    open: InboxListedConversation,
): InboxListedConversation => {
    const numbers = {
        open_count: open.open_count,
        inbound_count: open.inbound_count,
        answered_count: open.answered_count ?? item.answered_count,
        last_message_at: open.last_message_at,
        last_inbound_at: open.last_inbound_at,
    };

    if (isDirectConversation(item)) {
        return { ...item, ...numbers, last_message: openLastMessage(item) };
    }

    return { ...item, ...numbers };
};

const conversationList = computed(() => {
    const open = props.conversation;

    return (props.conversations?.data ?? []).map((item) => {
        if (open && isSamePostCard(item, open)) {
            return withOpenConversationCounts(item, open);
        }

        return item;
    });
});
const directMessageConversations = computed(() =>
    conversationList.value.filter(isDirectConversation),
);

const postConversations = computed(() =>
    conversationList.value.filter(isPostConversation),
);

const openDirectMessageConversation = computed(
    (): InboxDirectConversation | null => {
        if (props.conversation && isDirectConversation(props.conversation)) {
            return props.conversation;
        }

        return null;
    },
);

const postConversation = computed((): InboxPostConversation | null => {
    if (props.conversation && isPostConversation(props.conversation)) {
        return props.conversation;
    }

    return null;
});

const messageList = computed(() => props.messages?.data ?? []);
const conversationThreadList = computed(
    () => props.conversationMessages?.data ?? [],
);

const { newMessageIds, forgetNewComments } = useInboxRealtime({
    view: () => props.view,
    conversation: () => props.conversation,
    messages: () => conversationThreadList.value,
    filters: () => props.filters,
});

watch(
    () => props.conversation?.id,
    () => forgetNewComments(),
);

watch(
    () => [props.view, JSON.stringify(props.filters)] as const,
    () => {
        showsConversationOnMobile.value = false;
    },
);

const isMobile = (): boolean => window.matchMedia('(max-width: 767px)').matches;

/** On a phone the posts list and the conversation take turns on screen: picking a post shows its conversation. */
const revealConversationOnMobile = (): void => {
    if (isMobile()) {
        isPostsPanelOpen.value = false;
    }
};

onMounted(() => {
    if (props.isConversationOpened) {
        revealConversationOnMobile();
    }
});

const hasOnlyReviews = (channel: InboxChannel): boolean => {
    if (!channel.kinds.includes('review')) {
        return false;
    }

    return !channel.kinds.includes('comment');
};

const isReviewOnly = (channelIds: string[]): boolean => {
    const scope = channelsInScope(channelIds);

    if (blank(scope)) {
        return false;
    }

    return scope.every(hasOnlyReviews);
};

const scopedChannelIds = computed((): string[] => {
    if (filled(props.filters.channel)) {
        return [props.filters.channel];
    }

    return props.filters.channels;
});

const selectedPlatform = computed((): PlatformValue | null => {
    const platforms = new Set(
        props.inboxChannels
            .filter((channel) => scopedChannelIds.value.includes(channel.id))
            .map((channel) => channel.platform),
    );

    if (platforms.size !== 1) {
        return null;
    }

    return [...platforms][0];
});

const isReviewOnlyScope = computed(() => isReviewOnly(scopedChannelIds.value));

watch(
    () => [props.view, showsViewToggle.value] as const,
    ([view, showsToggle]) => {
        if (showsToggle && props.filters.tab === 'comments') {
            rememberCommentsView(view);
        }
    },
    { immediate: true },
);

watch(
    () => [props.view, props.filters.posts] as const,
    ([view, posts]) => {
        if (view === 'post') {
            rememberPosts(posts);
        }
    },
    { immediate: true },
);

const isBackOnComments = (changed: InboxFiltersData): boolean => {
    if (changed.tab !== 'comments') {
        return false;
    }

    return props.filters.tab !== 'comments';
};

const opensReviewOnlyPosts = (
    view: InboxView,
    filters: InboxFiltersData,
): boolean => {
    if (view !== 'post' || blank(filters.channels)) {
        return false;
    }

    return isReviewOnly(filters.channels);
};

const applyFilters = (view: InboxView, filters: InboxFiltersData): void => {
    if (opensReviewOnlyPosts(view, filters)) {
        router.get(inboxViewUrl('list', filters));

        return;
    }

    applyInboxFilters(view, filters, {
        onStart: () => {
            isApplyingFilters.value = true;
        },
        onFinish: () => {
            isApplyingFilters.value = false;
        },
    });
};

const changeFilters = (changed: InboxFiltersData): void => {
    if (isBackOnComments(changed)) {
        applyFilters(commentsView(), { ...changed, posts: rememberedPosts() });

        return;
    }

    applyFilters(props.view, changed);
};

const isApplyingFilters = ref(false);

const busyClass = computed((): string => {
    if (isApplyingFilters.value) {
        return 'pointer-events-none opacity-60';
    }

    return '';
});

const resetFilters = (): void => {
    changeFilters({
        ...DEFAULT_INBOX_FILTERS,
        tab: props.filters.tab,
        channel: props.filters.channel,
    });
};

const openConversationProp = (): 'directMessages' | 'conversationMessages' => {
    if (isMessagesView.value) {
        return 'directMessages';
    }

    return 'conversationMessages';
};

const inboxItemUrl = (conversation: InboxListedConversation): string => {
    if (conversation.id) {
        return conversationUrl(conversation.id, props.filters);
    }

    return inboxPostUrl(conversation.post_id ?? '', props.filters);
};

const selectConversation = (conversation: InboxListedConversation): void => {
    if (isMessagesView.value) {
        showsConversationOnMobile.value = true;
    }

    if (isSamePostCard(conversation, props.conversation)) {
        revealConversationOnMobile();

        return;
    }

    const threadProp = openConversationProp();

    router.get(
        inboxItemUrl(conversation),
        {},
        {
            preserveState: true,
            preserveScroll: true,
            only: ['conversation', threadProp, 'isConversationOpened'],
            reset: [threadProp],
            onSuccess: revealConversationOnMobile,
        },
    );
};

const isDesktop = useMediaQuery('(min-width: 768px)');

const isPostsPanelOpen = ref(false);

/** "Resolve this conversation" only targets a conversation the user can see. */
const isConversationVisible = computed((): boolean => {
    if (isPostView.value) {
        return true;
    }

    if (!isMessagesView.value) {
        return false;
    }

    if (isDesktop.value) {
        return true;
    }

    return showsConversationOnMobile.value;
});

const bulkResolveConversationId = computed((): string | null => {
    if (!isConversationVisible.value) {
        return null;
    }

    return props.conversation?.id ?? null;
});

const togglePostsPanel = (): void => {
    isPostsPanelOpen.value = !isPostsPanelOpen.value;
};

const selectedIndex = computed(() =>
    conversationList.value.findIndex((item) =>
        isSamePostCard(item, props.conversation),
    ),
);

const page = usePage();

const postList = useTemplateRef<InstanceType<typeof InboxPostList>>('postList');

const hasMoreConversations = computed(() =>
    filled(page.scrollProps?.conversations?.nextPage),
);

const hasPreviousConversation = computed(() => selectedIndex.value > 0);

const hasNextConversation = computed((): boolean => {
    if (selectedIndex.value === -1) {
        return false;
    }

    if (selectedIndex.value < conversationList.value.length - 1) {
        return true;
    }

    return hasMoreConversations.value;
});

const selectAdjacentConversation = (direction: -1 | 1): void => {
    const target = selectedIndex.value + direction;
    const sibling = conversationList.value[target];

    if (sibling) {
        selectConversation(sibling);

        return;
    }

    if (direction === 1 && hasMoreConversations.value) {
        postList.value?.loadMore(() => {
            const loaded = conversationList.value[target];

            if (loaded) {
                selectConversation(loaded);
            }
        });
    }
};

const isAllPosts = computed(() => props.filters.posts === 'all');

const toggleAllPosts = (): void => {
    changeFilters({ ...props.filters, posts: otherPostsFilter() });
};

const otherPostsFilter = (): InboxPostsFilter => {
    if (isAllPosts.value) {
        return 'commented';
    }

    return 'all';
};

const hasNoDirectConversations = computed(() => blank(conversationList.value));

/** By post keeps its posts column while it has something to list; otherwise the empty state takes the page, as in List and Messages. */
const showsPostsColumn = computed((): boolean => {
    if (filled(postConversations.value) || filled(postConversation.value)) {
        return true;
    }

    return isAllPosts.value;
});

const showsDirectMessageColumns = computed((): boolean => {
    if (!props.hasConversations) {
        return false;
    }

    return !hasNoDirectConversations.value;
});

/** Whether the tab shows a list column next to the open conversation. */
const hasListColumn = computed((): boolean => {
    if (showsMentionsAvailability.value) {
        return false;
    }

    if (isMessagesView.value) {
        return showsDirectMessageColumns.value;
    }

    if (isPostView.value) {
        return showsPostsColumn.value;
    }

    return false;
});

/** On a desktop with a list column, the notices sit at the top of the conversation pane instead of above both columns. */
const showsNoticesInPane = computed((): boolean => {
    if (!hasBanners.value || !isDesktop.value) {
        return false;
    }

    return hasListColumn.value;
});

const showsNoticesAbovePanes = computed((): boolean => {
    if (!hasBanners.value) {
        return false;
    }

    if (showsNoticesInPane.value) {
        return false;
    }

    return true;
});

const showsFilteredListEmpty = computed((): boolean => {
    if (filled(messageList.value)) {
        return false;
    }

    return isFiltered.value;
});

const feedOpenCount = computed((): number => {
    const visibleTab = props.visibleTabs.find(
        ({ tab }) => tab === props.filters.tab,
    );

    if (!visibleTab) {
        return 0;
    }

    return visibleTab.count;
});

const feedMode = computed((): InboxFeedMode => {
    if (isMentionsTab.value) {
        return 'mentions';
    }

    if (isReviewOnlyScope.value) {
        return 'reviews';
    }

    return 'comments';
});

const answeredRecentlyCountOrZero = computed(
    () => props.answeredRecentlyCount ?? 0,
);

const selectedConversationId = computed(() => props.conversation?.id ?? null);

const conversationKey = computed((): string => {
    if (!props.conversation) {
        return '';
    }

    return postCardKey(props.conversation);
});

const selectPreviousConversation = (): void => {
    selectAdjacentConversation(-1);
};

const selectNextConversation = (): void => {
    selectAdjacentConversation(1);
};
</script>

<template>
    <Head :title="$t('inbox.title')" />

    <AppLayout full-width>
        <template #header>
            <HeaderTitle :icon="IconMessages">
                <div class="flex min-w-0 items-center gap-2">
                    <h1
                        class="truncate font-heading text-xl leading-tight font-medium text-foreground"
                        data-testid="header-title"
                    >
                        {{ $t('inbox.title') }}
                    </h1>
                    <Deferred v-if="hasInboxChannels" data="inboxScore">
                        <template #fallback>
                            <Skeleton
                                class="h-4 w-28"
                                data-testid="inbox-score-skeleton"
                            />
                        </template>
                        <InboxScoreBadge
                            v-if="scoredInboxScore"
                            :score="scoredInboxScore"
                            :channels="inboxChannels"
                            :channel-ids="scopedChannelIds"
                        />
                    </Deferred>
                </div>
            </HeaderTitle>
        </template>
        <template v-if="showsViewToggle" #header-actions>
            <InboxHeader
                :view="view"
                :filters="filters"
                class="max-md:hidden"
            />
        </template>

        <div
            v-if="!hasInboxChannels"
            class="flex min-h-0 min-w-0 flex-1 flex-col"
            data-testid="inbox-page"
        >
            <InboxFilters
                :filters="filters"
                :channels="inboxChannels"
                :filter-channels="filterChannels"
                :tabs="visibleTabs"
                shows-tabs-only
                @change="changeFilters"
            />
            <div class="flex min-h-0 flex-1 flex-col" data-testid="inbox-panes">
                <InboxEmptyState :filtered="false" :tab="filters.tab" />
            </div>
        </div>

        <div
            v-else
            class="flex min-h-0 min-w-0 flex-1 flex-col"
            data-testid="inbox-page"
        >
            <InboxFilters
                :filters="filters"
                :channels="inboxChannels"
                :filter-channels="filterChannels"
                :tabs="visibleTabs"
                :shows-tabs-only="showsMentionsAvailability"
                @change="changeFilters"
            >
                <template v-if="canReply" #actions>
                    <InboxBulkResolveMenu
                        :channel-ids="scopedChannelIds"
                        :conversation-id="bulkResolveConversationId"
                        :tab="filters.tab"
                    />
                </template>
                <template v-if="showsViewToggle" #view>
                    <InboxHeader
                        :view="view"
                        :filters="filters"
                        class="md:hidden"
                    />
                </template>
            </InboxFilters>

            <InboxNotices
                v-if="showsNoticesAbovePanes"
                class="mx-4 mt-4 shrink-0 md:mx-8"
                :tab="filters.tab"
                :notices="channelNotices"
                @dismiss="syncErrors.dismiss"
            />

            <div
                class="flex min-h-0 flex-1 flex-col transition-opacity"
                :class="busyClass"
                :aria-busy="isApplyingFilters"
                data-testid="inbox-panes"
            >
                <div
                    v-if="showsMentionsAvailability"
                    class="min-h-0 flex-1 overflow-y-auto overscroll-contain px-4 md:px-8"
                    data-testid="inbox-list"
                >
                    <InboxMentionsAvailability :networks="mentionNetworks" />
                </div>

                <div
                    v-else-if="isMessagesView"
                    class="flex min-h-0 flex-1 flex-col md:flex-row"
                    data-testid="inbox-messages"
                >
                    <InboxListeningState
                        v-if="!hasConversations"
                        :channels="inboxChannels"
                        :backfill-days="backfillDays"
                        tab="messages"
                    />
                    <InboxEmptyState
                        v-else-if="hasNoDirectConversations"
                        :filtered="true"
                        tab="messages"
                        :resettable="isFiltered"
                        @reset="resetFilters"
                    />
                    <template v-else>
                        <InboxDirectList
                            class="w-full shrink-0 px-4 max-md:min-h-0 max-md:flex-1 md:w-[300px] md:border-e md:border-border md:ps-8 md:pe-4"
                            :class="{
                                'max-md:hidden': showsConversationOnMobile,
                            }"
                            :conversations="directMessageConversations"
                            :selected-id="selectedConversationId"
                            @select="selectConversation"
                        />
                        <div
                            ref="conversationColumn"
                            class="flex min-h-0 min-w-0 flex-1 flex-col"
                            :class="{
                                'max-md:hidden': !showsConversationOnMobile,
                            }"
                            data-testid="inbox-direct-message-pane"
                        >
                            <InboxNotices
                                v-if="showsNoticesInPane"
                                class="mt-4 shrink-0 md:ms-8 md:me-8"
                                :tab="filters.tab"
                                :notices="channelNotices"
                                @dismiss="syncErrors.dismiss"
                            />
                            <InboxDirectMessageConversation
                                v-if="openDirectMessageConversation"
                                :key="openDirectMessageConversation.id"
                                :conversation="openDirectMessageConversation"
                                :messages="directMessageList"
                                :channel="conversationChannel"
                                :can-reply="canReply"
                                @back="showConversationList"
                            />
                        </div>
                    </template>
                </div>

                <div
                    v-else-if="isPostView"
                    class="flex min-h-0 flex-1 flex-col md:flex-row"
                    data-testid="inbox-by-post"
                >
                    <template v-if="showsPostsColumn">
                        <InboxPostList
                            ref="postList"
                            class="w-full shrink-0 px-4 max-md:min-h-0 max-md:flex-1 md:w-[300px] md:border-e md:border-border md:ps-8 md:pe-4"
                            :class="{ 'max-md:hidden': !isPostsPanelOpen }"
                            :conversations="postConversations"
                            :selected="postConversation"
                            :shows-all-posts="isAllPosts"
                            @select="selectConversation"
                            @toggle-all-posts="toggleAllPosts"
                            @collapse="togglePostsPanel"
                        />
                        <div
                            ref="conversationColumn"
                            data-testid="inbox-conversation-column"
                            class="flex min-h-0 min-w-0 flex-1 flex-col gap-4 overflow-y-auto overscroll-contain px-4 pt-4 md:block md:px-8"
                            :class="{ 'max-md:hidden': isPostsPanelOpen }"
                        >
                            <InboxNotices
                                v-if="showsNoticesInPane"
                                class="mx-auto mb-4 w-full max-w-[725px]"
                                :tab="filters.tab"
                                :notices="channelNotices"
                                @dismiss="syncErrors.dismiss"
                            />
                            <template v-if="postConversation">
                                <InboxPostNavigator
                                    v-if="!isPostsPanelOpen"
                                    class="me-10 md:hidden"
                                    :conversation="postConversation"
                                    :has-previous="hasPreviousConversation"
                                    :has-next="hasNextConversation"
                                    @show-posts="togglePostsPanel"
                                    @previous="selectPreviousConversation"
                                    @next="selectNextConversation"
                                />
                                <InboxConversation
                                    :key="conversationKey"
                                    :conversation="postConversation"
                                    :threads="conversationThreadList"
                                    :channel="conversationChannel"
                                    :can-reply="canReply"
                                    :new-message-ids="newMessageIds"
                                    :hides-status-line-on-mobile="
                                        !isPostsPanelOpen
                                    "
                                />
                            </template>
                            <InboxListeningState
                                v-else-if="!hasConversations"
                                :channels="inboxChannels"
                                :backfill-days="backfillDays"
                                tab="comments"
                            />
                            <InboxEmptyState
                                v-else
                                :filtered="true"
                                :resettable="isFiltered"
                                @reset="resetFilters"
                            />
                        </div>
                    </template>
                    <InboxListeningState
                        v-else-if="!hasConversations"
                        :channels="inboxChannels"
                        :backfill-days="backfillDays"
                        tab="comments"
                    />
                    <InboxEmptyState
                        v-else
                        :filtered="true"
                        :resettable="isFiltered"
                        @reset="resetFilters"
                    />
                </div>

                <div
                    v-else
                    class="flex min-h-0 flex-1 flex-col overflow-y-auto overscroll-contain"
                    data-testid="inbox-list"
                >
                    <InboxListeningState
                        v-if="!hasConversations"
                        :channels="inboxChannels"
                        :backfill-days="backfillDays"
                        :tab="filters.tab"
                    />
                    <InboxEmptyState
                        v-else-if="showsFilteredListEmpty"
                        :filtered="true"
                        :tab="filters.tab"
                        :resettable="isFiltered"
                        @reset="resetFilters"
                    />
                    <InboxFeed
                        v-else
                        :messages="messageList"
                        :channels="inboxChannels"
                        :can-reply="canReply"
                        :answered-recently-count="answeredRecentlyCountOrZero"
                        :open-count="feedOpenCount"
                        :mode="feedMode"
                        :platform="selectedPlatform"
                    />
                </div>
            </div>
        </div>
    </AppLayout>
</template>
