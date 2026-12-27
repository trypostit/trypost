<script setup lang="ts">
import { Deferred, Head, router, usePage } from '@inertiajs/vue3';
import { IconMessages } from '@tabler/icons-vue';
import { useMediaQuery } from '@vueuse/core';
import { computed, nextTick, onMounted, ref, useTemplateRef, watch } from 'vue';

import InboxBulkResolveMenu from '@/components/app/inbox/InboxBulkResolveMenu.vue';
import InboxConversation from '@/components/app/inbox/InboxConversation.vue';
import InboxDirectList from '@/components/app/inbox/InboxDirectList.vue';
import InboxDirectThread from '@/components/app/inbox/InboxDirectThread.vue';
import InboxEmptyState from '@/components/app/inbox/InboxEmptyState.vue';
import InboxFeed from '@/components/app/inbox/InboxFeed.vue';
import InboxFilters from '@/components/app/inbox/InboxFilters.vue';
import InboxHeader from '@/components/app/inbox/InboxHeader.vue';
import InboxListeningState from '@/components/app/inbox/InboxListeningState.vue';
import InboxMentionsAvailability from '@/components/app/inbox/InboxMentionsAvailability.vue';
import InboxPostList from '@/components/app/inbox/InboxPostList.vue';
import InboxPostNavigator from '@/components/app/inbox/InboxPostNavigator.vue';
import InboxReconnectBanner from '@/components/app/inbox/InboxReconnectBanner.vue';
import InboxScoreBadge from '@/components/app/inbox/InboxScoreBadge.vue';
import InboxSyncErrorBanner from '@/components/app/inbox/InboxSyncErrorBanner.vue';
import HeaderTitle from '@/components/HeaderTitle.vue';
import { Skeleton } from '@/components/ui/skeleton';
import { useInboxRealtime } from '@/composables/app/inbox/useInboxRealtime';
import { useInboxSyncErrors } from '@/composables/app/inbox/useInboxSyncErrors';
import AppLayout from '@/layouts/AppLayout.vue';
import {
    applyInboxFilters,
    channelShowsInTab,
    commentsView,
    conversationUrl,
    inboxPostUrl,
    inboxViewUrl,
    isInboxFiltered,
    isSameInboxItem,
    rememberPosts,
    rememberCommentsView,
    rememberedPosts,
    syncErrorInTab,
    byCreatedAt,
    inboxItemKey,
} from '@/lib/app/inbox';
import { blank, filled } from '@/lib/helpers';
import { store as dismissReorderHint } from '@/routes/app/inbox/reorder-hint';
import type {
    InboxChannel,
    InboxCommentScore,
    InboxConversation as InboxConversationData,
    InboxFilterChannel,
    InboxFilters as InboxFiltersData,
    InboxMentionNetwork,
    InboxMessage,
    InboxPostConversation,
    InboxPostsFilter,
    InboxScrollProp,
    InboxTabCounts,
    InboxView,
} from '@/types/app/inbox';

const props = defineProps<{
    view: InboxView;
    filters: InboxFiltersData;
    conversations: InboxScrollProp<InboxPostConversation> | null;
    conversation: InboxPostConversation | null;
    conversationMessages: InboxScrollProp<InboxMessage> | null;
    directMessages: InboxScrollProp<InboxMessage> | null;
    isConversationOpened: boolean;
    messages: InboxScrollProp<InboxMessage> | null;
    answeredRecentlyCount: number | null;
    tabCounts: InboxTabCounts;
    commentScore?: InboxCommentScore;
    mentionsAvailability: InboxMentionNetwork[];
    inboxChannels: InboxChannel[];
    filterChannels: InboxFilterChannel[];
    hasInboxChannels: boolean;
    hasConversations: boolean;
    showsReorderHint: boolean;
    backfillDays: number;
    canReply: boolean;
}>();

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

    return !props.inboxChannels.some((channel) => channel.supports_mentions);
});

const isFiltered = computed(() => isInboxFiltered(props.filters));

/** The channels the filters keep: the picked ones, or every channel when none is picked. */
const channelsInScope = (channelIds: string[]): InboxChannel[] => {
    if (blank(channelIds)) {
        return props.inboxChannels;
    }

    return props.inboxChannels.filter((channel) => channelIds.includes(channel.id));
};

const canSync = (channel: InboxChannel): boolean => {
    if (!channel.has_inbox_access) {
        return false;
    }

    return channel.is_connected;
};

const channelsWithoutAccess = computed(() =>
    props.inboxChannels.filter((channel) => {
        if (canSync(channel)) {
            return false;
        }

        return channelShowsInTab(channel, props.filters.tab);
    }),
);

const syncErrors = useInboxSyncErrors();

/** Channels that can sync but whose sync for this tab stopped, with why. */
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
        if (!channel.supports_mentions || !canSync(channel)) {
            return false;
        }

        return !channel.has_mention_access;
    });
});

const channelsWithoutMessageAccess = computed((): InboxChannel[] => {
    if (!isMessagesView.value) {
        return [];
    }

    return props.inboxChannels.filter((channel) => {
        if (!channel.supports_direct_messages || !canSync(channel)) {
            return false;
        }

        return !channel.has_direct_message_access;
    });
});

const hasBanners = computed((): boolean =>
    [
        channelsWithoutAccess.value,
        channelsWithoutMentionAccess.value,
        channelsWithoutMessageAccess.value,
        channelsWithSyncError.value,
    ].some(filled),
);

const directMessageList = computed(() => props.directMessages?.data ?? []);

const showsThreadOnMobile = ref(props.isConversationOpened);

const showConversationList = (): void => {
    showsThreadOnMobile.value = false;
};

const conversationChannel = computed(
    () =>
        props.inboxChannels.find(
            (channel) => channel.id === props.conversation?.channel.id,
        ) ?? null,
);

const newerOf = (newest: InboxMessage | null, message: InboxMessage): InboxMessage => {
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
    directMessageList.value.reduce<InboxMessage | null>(newerOf, null),
);

/**
 * The open post or conversation is read again after every action, so its card
 * takes those numbers; the rest of the list stays as loaded until a reorder.
 */
const openLastMessage = (item: InboxPostConversation): InboxMessage | null | undefined => {
    if (isMessagesView.value && newestDirectMessage.value) {
        return newestDirectMessage.value;
    }

    return item.last_message;
};

const withOpenNumbers = (item: InboxPostConversation, open: InboxPostConversation): InboxPostConversation => ({
    ...item,
    open_count: open.open_count,
    inbound_count: open.inbound_count,
    answered_count: open.answered_count ?? item.answered_count,
    last_message_at: open.last_message_at,
    last_inbound_at: open.last_inbound_at,
    last_message: openLastMessage(item),
});

const conversationList = computed(() => {
    const open = props.conversation;

    return (props.conversations?.data ?? []).map((item) => {
        if (open && isSameInboxItem(item, open)) {
            return withOpenNumbers(item, open);
        }

        return item;
    });
});
const isStoredConversation = (item: InboxPostConversation): item is InboxConversationData => filled(item.id);

/** Direct message conversations always exist; only By post lists posts without one. */
const directConversations = computed(() => conversationList.value.filter(isStoredConversation));

const directConversation = computed((): InboxConversationData | null => {
    if (props.conversation && isStoredConversation(props.conversation)) {
        return props.conversation;
    }

    return null;
});

const messageList = computed(() => props.messages?.data ?? []);
const conversationThreadList = computed(() => props.conversationMessages?.data ?? []);

const {
    hasNewElsewhere,
    hasNewComments,
    isReordering,
    newMessageIds,
    reorder,
    acknowledgeNewComments,
    forgetNewComments,
} = useInboxRealtime({
    view: () => props.view,
    conversation: () => props.conversation,
    messages: () => conversationThreadList.value,
    listMessages: () => messageList.value,
    filters: () => props.filters,
});

watch(
    () => props.conversation?.id,
    () => forgetNewComments(),
);

watch(
    () => [props.view, JSON.stringify(props.filters)] as const,
    () => {
        showsThreadOnMobile.value = false;
    },
);

const isMobile = (): boolean => window.matchMedia('(max-width: 767px)').matches;

const revealConversationOnMobile = async (): Promise<void> => {
    await nextTick();

    if (isMobile()) {
        conversationColumn.value?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
};

onMounted(() => {
    if (props.isConversationOpened) {
        revealConversationOnMobile();
    }
});

/** Whether every channel the filters keep has reviews and no comments. */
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

/** The network of the picked channels, when they all share one. */
const selectedPlatform = computed((): string | null => {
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
    ([view, togglable]) => {
        if (togglable && props.filters.tab === 'comments') {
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

const opensReviewOnlyPosts = (view: InboxView, filters: InboxFiltersData): boolean => {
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

    applyInboxFilters(view, filters);
};

const changeFilters = (changed: InboxFiltersData): void => {
    if (isBackOnComments(changed)) {
        applyFilters(commentsView(), { ...changed, posts: rememberedPosts() });

        return;
    }

    applyFilters(props.view, changed);
};

const threadPropOfView = (): 'directMessages' | 'conversationMessages' => {
    if (isMessagesView.value) {
        return 'directMessages';
    }

    return 'conversationMessages';
};

const inboxItemUrl = (conversation: InboxPostConversation): string => {
    if (conversation.id) {
        return conversationUrl(conversation.id, props.filters);
    }

    return inboxPostUrl(conversation.post_id ?? '', props.filters);
};

const selectConversation = (conversation: InboxPostConversation): void => {
    if (isMessagesView.value) {
        showsThreadOnMobile.value = true;
    }

    if (isSameInboxItem(conversation, props.conversation)) {
        revealConversationOnMobile();

        return;
    }

    const threadProp = threadPropOfView();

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

    return isDesktop.value || showsThreadOnMobile.value;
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
    conversationList.value.findIndex((item) => isSameInboxItem(item, props.conversation)),
);

const page = usePage();

const postList = useTemplateRef<InstanceType<typeof InboxPostList>>('postList');

const hasMoreConversations = computed(() => filled(page.scrollProps?.conversations?.nextPage));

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

const selectSibling = (direction: -1 | 1): void => {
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

const hideReorderHint = (): void => {
    if (!props.showsReorderHint) {
        return;
    }

    router.post(
        dismissReorderHint.url(),
        {},
        { async: true, preserveScroll: true, preserveState: true, preserveUrl: true, only: ['showsReorderHint'] },
    );
};

const reorderPosts = (): void => {
    hideReorderHint();
    reorder();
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

const showsReorderHintNow = computed((): boolean => {
    if (!props.showsReorderHint) {
        return false;
    }

    return isDesktop.value || isPostsPanelOpen.value;
});

const hasNoDirectConversations = computed(() => blank(conversationList.value));

const showsFilteredListEmpty = computed((): boolean => {
    if (filled(messageList.value)) {
        return false;
    }

    return isFiltered.value;
});

const feedOpenCount = computed((): number => {
    if (isMentionsTab.value) {
        return props.tabCounts.mentions ?? 0;
    }

    return props.tabCounts.comments;
});

const feedMode = computed((): 'mentions' | 'comments' => {
    if (isMentionsTab.value) {
        return 'mentions';
    }

    return 'comments';
});

const answeredRecentlyCountOrZero = computed(() => props.answeredRecentlyCount ?? 0);

const selectedConversationId = computed(() => props.conversation?.id ?? null);

const conversationKey = computed((): string => {
    if (!props.conversation) {
        return '';
    }

    return inboxItemKey(props.conversation);
});

const conversationColumnClass = computed((): string => {
    if (isPostsPanelOpen.value) {
        return 'max-md:pt-3';
    }

    return 'max-md:pt-[15px]';
});

const selectPreviousConversation = (): void => {
    selectSibling(-1);
};

const selectNextConversation = (): void => {
    selectSibling(1);
};
</script>

<template>
    <Head :title="$t('inbox.title')" />

    <AppLayout full-width>
        <template #header>
            <div class="flex min-w-0 items-center gap-3">
                <HeaderTitle :title="$t('inbox.title')" :icon="IconMessages" />
                <Deferred v-if="hasInboxChannels" data="commentScore">
                    <template #fallback>
                        <Skeleton
                            class="size-9 shrink-0 rounded-full"
                            data-testid="inbox-score-skeleton"
                        />
                    </template>
                    <InboxScoreBadge
                        v-if="commentScore"
                        :score="commentScore"
                        :channels="inboxChannels"
                        :channel-ids="scopedChannelIds"
                    />
                </Deferred>
            </div>
        </template>
        <template v-if="hasInboxChannels && showsViewToggle" #header-actions>
            <InboxHeader :view="view" :filters="filters" class="max-md:hidden" />
        </template>

        <div
            v-if="!hasInboxChannels"
            class="flex h-full min-w-0 flex-1 flex-col gap-6 px-4 pt-2 pb-10 md:px-8"
            data-testid="inbox-page"
        >
            <InboxEmptyState :filtered="false" />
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
                :counts="tabCounts"
                :tabs-only="showsMentionsAvailability"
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
                    <InboxHeader :view="view" :filters="filters" class="md:hidden" />
                </template>
            </InboxFilters>

            <div
                v-if="hasBanners"
                class="flex flex-col gap-2 px-4 pt-4 md:px-8"
            >
                <InboxReconnectBanner
                    v-for="channel in channelsWithoutAccess"
                    :key="channel.id"
                    :channel="channel"
                    :tab="filters.tab"
                />
                <InboxReconnectBanner
                    v-for="channel in channelsWithoutMentionAccess"
                    :key="`mentions-${channel.id}`"
                    :channel="channel"
                    mentions
                />
                <InboxReconnectBanner
                    v-for="channel in channelsWithoutMessageAccess"
                    :key="`messages-${channel.id}`"
                    :channel="channel"
                    messages
                />
                <InboxSyncErrorBanner
                    v-for="{ channel, error } in channelsWithSyncError"
                    :key="`sync-${channel.id}-${error.kind}`"
                    :channel="channel"
                    :error="error"
                    :tab="filters.tab"
                    @dismiss="syncErrors.dismiss"
                />
            </div>

            <div
                v-if="showsMentionsAvailability"
                class="min-h-0 flex-1 overflow-y-auto px-4"
                data-testid="inbox-list"
            >
                <InboxMentionsAvailability :networks="mentionsAvailability" />
            </div>

            <div
                v-else-if="isMessagesView"
                class="flex min-h-0 flex-1 flex-col md:flex-row"
                data-testid="inbox-messages"
            >
                <InboxListeningState
                    v-if="!hasConversations"
                    class="flex-1 px-4 md:px-8"
                    :channels="inboxChannels"
                    :backfill-days="backfillDays"
                    messages
                />
                <InboxEmptyState
                    v-else-if="hasNoDirectConversations"
                    :filtered="true"
                    messages
                    class="px-4 pt-10 md:px-8"
                />
                <template v-else>
                    <InboxDirectList
                        class="w-full shrink-0 px-4 pt-4 max-md:min-h-0 max-md:flex-1 md:w-[300px] md:border-e md:border-border md:ps-8 md:pe-4"
                        :class="{ 'max-md:hidden': showsThreadOnMobile }"
                        :conversations="directConversations"
                        :selected-id="selectedConversationId"
                        :has-new="hasNewElsewhere"
                        :reordering="isReordering"
                        @select="selectConversation"
                        @show-new="reorder"
                    />
                    <div
                        ref="conversationColumn"
                        class="flex min-h-0 min-w-0 flex-1 flex-col"
                        :class="{ 'max-md:hidden': !showsThreadOnMobile }"
                        data-testid="inbox-dm-pane"
                    >
                        <InboxDirectThread
                            v-if="directConversation"
                            :key="directConversation.id"
                            :conversation="directConversation"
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
                class="flex min-h-0 flex-1 flex-col overflow-y-auto px-4 md:flex-row md:overflow-visible md:px-8"
                data-testid="inbox-by-post"
            >
                <InboxPostList
                    ref="postList"
                    class="w-full shrink-0 pt-4 max-md:max-h-[50dvh] max-md:pt-[15px] max-md:border-b max-md:border-border max-md:pb-4 md:w-[268px] md:border-e md:border-border md:pe-4"
                    :class="{ 'max-md:hidden': !isPostsPanelOpen }"
                    :conversations="conversationList"
                    :selected="conversation"
                    :has-new-elsewhere="hasNewElsewhere"
                    :reordering="isReordering"
                    :all-posts="isAllPosts"
                    :shows-hint="showsReorderHintNow"
                    @select="selectConversation"
                    @reorder="reorderPosts"
                    @toggle-all-posts="toggleAllPosts"
                    @dismiss-hint="hideReorderHint"
                    @collapse="togglePostsPanel"
                />
                <div
                    ref="conversationColumn"
                    data-testid="inbox-conversation-column"
                    class="min-w-0 flex-1 scroll-mt-4 pt-4 max-md:flex max-md:flex-col max-md:gap-4 md:min-h-0 md:overflow-y-auto md:ps-4"
                    :class="conversationColumnClass"
                >
                    <template v-if="conversation">
                        <InboxPostNavigator
                            v-if="!isPostsPanelOpen"
                            class="me-10 md:hidden"
                            :conversation="conversation"
                            :has-previous="hasPreviousConversation"
                            :has-next="hasNextConversation"
                            @toggle="togglePostsPanel"
                            @previous="selectPreviousConversation"
                            @next="selectNextConversation"
                        />
                        <InboxConversation
                            :key="conversationKey"
                            :conversation="conversation"
                            :threads="conversationThreadList"
                            :channel="conversationChannel"
                            :can-reply="canReply"
                            :new-message-ids="newMessageIds"
                            :has-new-comments="hasNewComments"
                            :hides-status-line-on-mobile="!isPostsPanelOpen"
                            @show-new="acknowledgeNewComments"
                        />
                    </template>
                    <InboxListeningState
                        v-else-if="!hasConversations"
                        :channels="inboxChannels"
                        :backfill-days="backfillDays"
                    />
                    <InboxEmptyState v-else :filtered="true" />
                </div>
            </div>

            <div
                v-else
                class="min-h-0 flex-1 overflow-y-auto"
                data-testid="inbox-list"
            >
                <InboxListeningState
                    v-if="!hasConversations"
                    :channels="inboxChannels"
                    :backfill-days="backfillDays"
                    :mentions="isMentionsTab"
                />
                <InboxEmptyState
                    v-else-if="showsFilteredListEmpty"
                    :filtered="true"
                    :mentions="isMentionsTab"
                />
                <InboxFeed
                    v-else
                    :messages="messageList"
                    :channels="inboxChannels"
                    :can-reply="canReply"
                    :answered-recently-count="answeredRecentlyCountOrZero"
                    :open-count="feedOpenCount"
                    :mode="feedMode"
                    :reviews-only="isReviewOnlyScope"
                    :platform="selectedPlatform"
                    :has-new="hasNewElsewhere"
                    :reordering="isReordering"
                    @show-new="reorder"
                />
            </div>
        </div>
    </AppLayout>
</template>
