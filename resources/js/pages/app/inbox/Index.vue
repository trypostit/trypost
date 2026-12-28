<script setup lang="ts">
import { Deferred, Head, router, usePage } from '@inertiajs/vue3';
import { IconMessages } from '@tabler/icons-vue';
import { createReusableTemplate, useMediaQuery } from '@vueuse/core';
import { computed, ref, useTemplateRef, watch } from 'vue';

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
    conversationUrl,
    DEFAULT_INBOX_FILTERS,
    postCardKey,
    inboxPostUrl,
    inboxViewUrl,
    isDirectConversation,
    isInboxFiltered,
    isPostConversation,
    isSamePostCard,
    rememberedPosts,
    rememberPosts,
} from '@/lib/app/inbox/filters';
import { applyInboxFilters } from '@/lib/app/inbox/reload';
import { byCreatedAt } from '@/lib/app/inbox/threads';
import { blank, filled, transform } from '@/lib/helpers';
import {
    InboxConversationKind,
    InboxFeedMode,
    InboxPostsFilter,
    InboxReconnectReason,
    InboxTab,
    InboxView,
    type InboxChannel,
    type InboxChannelNotice,
    InboxChannelNoticeType,
    type InboxFilters as InboxFiltersData,
    type InboxMessage,
    type InboxPageProps,
    type InboxListedConversation,
    type InboxPostConversation,
    type InboxDirectConversation,
    type InboxDirectMessage,
} from '@/types/app/inbox';
import type { PlatformValue } from '@/types/platform';

const props = defineProps<InboxPageProps>();

const [DefineNotices, ReuseNotices] = createReusableTemplate<{
    noticesClass: string;
}>();

const isPostView = computed(() => props.view === InboxView.Post);

const isMentionsTab = computed(() => props.filters.tab === InboxTab.Mentions);

const isMessagesView = computed(() => props.view === InboxView.Messages);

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

        if (!filled(error)) {
            return [];
        }

        if (syncErrors.isDismissed(channel, error)) {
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
        if (!filled(channel.mentions)) {
            return false;
        }

        if (!canSync(channel)) {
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
        if (!filled(channel.direct_messages)) {
            return false;
        }

        if (!canSync(channel)) {
            return false;
        }

        return !channel.direct_messages.has_access;
    });
});

const reconnectNotices = computed((): InboxChannelNotice[] => [
    ...channelsWithoutInboxAccess.value.map((channel) => ({
        type: InboxChannelNoticeType.Reconnect,
        channel,
        reason: props.filters.tab,
    })),
    ...channelsWithoutMentionAccess.value.map((channel) => ({
        type: InboxChannelNoticeType.Reconnect,
        channel,
        reason: InboxReconnectReason.Mentions,
    })),
    ...channelsWithoutMessageAccess.value.map((channel) => ({
        type: InboxChannelNoticeType.Reconnect,
        channel,
        reason: InboxReconnectReason.MessageAccess,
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
            type: InboxChannelNoticeType.SyncError,
            channel,
            error,
        }));

    return [...reconnectNotices.value, ...syncErrorNotices];
});

const hasNotices = computed((): boolean => filled(channelNotices.value));

const directMessageList = computed(() =>
    transform(props.directMessages, ({ data }) => data, []),
);

const showsConversationOnMobile = ref(props.isConversationOpened);

const showConversationList = (): void => {
    showsConversationOnMobile.value = false;
};

const conversationChannel = computed((): InboxChannel | null => {
    const conversation = props.conversation;

    if (!filled(conversation)) {
        return null;
    }

    const channel = props.inboxChannels.find(
        ({ id }) => id === conversation.channel.id,
    );

    if (!filled(channel)) {
        return null;
    }

    return channel;
});

const newerMessage = <T extends InboxMessage>(
    newest: T | null,
    message: T,
): T => {
    if (!filled(newest)) {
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
    if (filled(newestDirectMessage.value)) {
        return newestDirectMessage.value;
    }

    return item.last_message;
};

const answeredCount = (
    item: InboxListedConversation,
    open: InboxListedConversation,
): number | undefined => {
    if (filled(open.answered_count)) {
        return open.answered_count;
    }

    return item.answered_count;
};

const withOpenConversationCounts = (
    item: InboxListedConversation,
    open: InboxListedConversation,
): InboxListedConversation => {
    const numbers = {
        open_count: open.open_count,
        inbound_count: open.inbound_count,
        answered_count: answeredCount(item, open),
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

    const conversations = transform(
        props.conversations,
        ({ data }) => data,
        [],
    );

    return conversations.map((item) => {
        if (filled(open) && isSamePostCard(item, open)) {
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
        if (
            filled(props.conversation) &&
            isDirectConversation(props.conversation)
        ) {
            return props.conversation;
        }

        return null;
    },
);

const postConversation = computed((): InboxPostConversation | null => {
    if (filled(props.conversation) && isPostConversation(props.conversation)) {
        return props.conversation;
    }

    return null;
});

const messageList = computed(() =>
    transform(props.messages, ({ data }) => data, []),
);
const conversationThreadList = computed(() =>
    transform(props.conversationMessages, ({ data }) => data, []),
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

const hasOnlyReviews = (channel: InboxChannel): boolean => {
    if (!channel.kinds.includes(InboxConversationKind.Review)) {
        return false;
    }

    return !channel.kinds.includes(InboxConversationKind.Comment);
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
    () => [props.view, props.filters.posts] as const,
    ([view, posts]) => {
        if (view === InboxView.Post) {
            rememberPosts(posts);
        }
    },
    { immediate: true },
);

/** Coming back to Comments from Mentions or Messages always opens By post. */
const isBackOnComments = (changed: InboxFiltersData): boolean => {
    if (changed.tab !== InboxTab.Comments) {
        return false;
    }

    return props.filters.tab !== InboxTab.Comments;
};

const opensReviewOnlyPosts = (
    view: InboxView,
    filters: InboxFiltersData,
): boolean => {
    if (view !== InboxView.Post) {
        return false;
    }

    if (blank(filters.channels)) {
        return false;
    }

    return isReviewOnly(filters.channels);
};

const isApplyingFilters = ref(false);

const applyFilters = (view: InboxView, filters: InboxFiltersData): void => {
    if (opensReviewOnlyPosts(view, filters)) {
        router.get(inboxViewUrl(InboxView.List, filters));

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
        applyFilters(InboxView.Post, { ...changed, posts: rememberedPosts() });

        return;
    }

    applyFilters(props.view, changed);
};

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
    if (filled(conversation.id)) {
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

/** On a phone the posts list and the conversation take turns on screen: picking a post shows its conversation. */
const revealConversationOnMobile = (): void => {
    if (isDesktop.value) {
        return;
    }

    isPostsPanelOpen.value = false;
};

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

const selectedConversationId = computed((): string | null =>
    transform(props.conversation, ({ id }) => id),
);

const bulkResolveConversationId = computed((): string | null => {
    if (!isConversationVisible.value) {
        return null;
    }

    return selectedConversationId.value;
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

    if (filled(sibling)) {
        selectConversation(sibling);

        return;
    }

    if (direction === 1 && hasMoreConversations.value) {
        postList.value?.loadMore(() => {
            const loaded = conversationList.value[target];

            if (filled(loaded)) {
                selectConversation(loaded);
            }
        });
    }
};

const isAllPosts = computed(() => props.filters.posts === InboxPostsFilter.All);

const changePostsFilter = (posts: InboxPostsFilter): void => {
    changeFilters({ ...props.filters, posts });
};

const hasNoDirectConversations = computed(() => blank(conversationList.value));

const showsDirectMessageColumns = computed((): boolean => {
    if (!props.hasConversations) {
        return false;
    }

    return !hasNoDirectConversations.value;
});

const hasListColumn = computed((): boolean => {
    if (showsMentionsAvailability.value) {
        return false;
    }

    if (isMessagesView.value) {
        return showsDirectMessageColumns.value;
    }

    return isPostView.value;
});

const showsNoticesInPane = computed((): boolean => {
    if (!hasNotices.value) {
        return false;
    }

    if (!isDesktop.value) {
        return false;
    }

    return hasListColumn.value;
});

const showsNoticesAbovePanes = computed((): boolean => {
    if (!hasNotices.value) {
        return false;
    }

    return !showsNoticesInPane.value;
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

    if (!filled(visibleTab)) {
        return 0;
    }

    return visibleTab.count;
});

const feedMode = computed((): InboxFeedMode => {
    if (isMentionsTab.value) {
        return InboxFeedMode.Mentions;
    }

    if (isReviewOnlyScope.value) {
        return InboxFeedMode.Reviews;
    }

    return InboxFeedMode.Comments;
});

const answeredRecentlyCountOrZero = computed(
    () => props.answeredRecentlyCount ?? 0,
);

const conversationKey = computed((): string => {
    if (!filled(props.conversation)) {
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
                            v-if="inboxScore"
                            :score="inboxScore"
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

            <DefineNotices v-slot="{ noticesClass }">
                <InboxNotices
                    :class="noticesClass"
                    :tab="filters.tab"
                    :notices="channelNotices"
                    @dismiss="syncErrors.dismiss"
                />
            </DefineNotices>

            <ReuseNotices
                v-if="showsNoticesAbovePanes"
                notices-class="mx-4 mt-4 shrink-0 md:mx-8"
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
                        :tab="InboxTab.Messages"
                    />
                    <InboxEmptyState
                        v-else-if="hasNoDirectConversations"
                        :filtered="true"
                        :tab="InboxTab.Messages"
                        :resettable="isFiltered"
                        @reset="resetFilters"
                    />
                    <template v-else>
                        <InboxDirectList
                            class="w-full shrink-0 px-4 max-md:min-h-0 max-md:flex-1 md:w-[312px] md:ps-8 md:pe-3"
                            :class="{
                                'max-md:hidden': showsConversationOnMobile,
                            }"
                            :conversations="directMessageConversations"
                            :selected-id="selectedConversationId"
                            @select="selectConversation"
                        />
                        <div
                            class="flex min-h-0 min-w-0 flex-1 flex-col"
                            :class="{
                                'max-md:hidden': !showsConversationOnMobile,
                            }"
                            data-testid="inbox-direct-message-pane"
                        >
                            <ReuseNotices
                                v-if="showsNoticesInPane"
                                notices-class="mt-4 shrink-0 md:ms-5 md:me-8"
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
                    <InboxPostList
                        ref="postList"
                        class="w-full shrink-0 px-4 max-md:min-h-0 max-md:flex-1 md:w-[312px] md:ps-8 md:pe-3"
                        :class="{ 'max-md:hidden': !isPostsPanelOpen }"
                        :conversations="postConversations"
                        :selected="postConversation"
                        :shows-all-posts="isAllPosts"
                        bordered
                        @select="selectConversation"
                        @change-posts-filter="changePostsFilter"
                        @collapse="togglePostsPanel"
                    />
                    <div
                        data-testid="inbox-conversation-column"
                        class="flex min-h-0 min-w-0 flex-1 flex-col gap-4 overflow-y-auto overscroll-contain px-4 pt-4 md:block md:ps-5 md:pe-8"
                        :class="{ 'max-md:hidden': isPostsPanelOpen }"
                    >
                        <ReuseNotices
                            v-if="showsNoticesInPane"
                            notices-class="mx-auto mb-4 w-full max-w-[757px]"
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
                                :hides-status-line-on-mobile="!isPostsPanelOpen"
                            />
                        </template>
                        <InboxListeningState
                            v-else-if="!hasConversations"
                            :channels="inboxChannels"
                            :backfill-days="backfillDays"
                            :tab="InboxTab.Comments"
                        />
                        <InboxEmptyState
                            v-else
                            :filtered="true"
                            :resettable="isFiltered"
                            @reset="resetFilters"
                        />
                    </div>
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
