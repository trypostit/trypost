<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { createReusableTemplate } from '@vueuse/core';
import { computed, useTemplateRef, watch } from 'vue';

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
import InboxPageTitle from '@/components/app/inbox/InboxPageTitle.vue';
import InboxPostList from '@/components/app/inbox/InboxPostList.vue';
import InboxPostNavigator from '@/components/app/inbox/InboxPostNavigator.vue';
import { useInboxConversationNavigation } from '@/composables/app/inbox/useInboxConversationNavigation';
import { useInboxFilterChanges } from '@/composables/app/inbox/useInboxFilterChanges';
import { useInboxPanels } from '@/composables/app/inbox/useInboxPanels';
import { useInboxRealtime } from '@/composables/app/inbox/useInboxRealtime';
import { useInboxSyncErrors } from '@/composables/app/inbox/useInboxSyncErrors';
import AppLayout from '@/layouts/AppLayout.vue';
import { isReviewOnly, scopePlatform } from '@/lib/app/inbox/channels';
import { withOpenConversation } from '@/lib/app/inbox/conversations';
import {
    isDirectConversation,
    isInboxFiltered,
    isPostConversation,
    postCardKey,
    channelIdsInScope,
} from '@/lib/app/inbox/filters';
import { inboxChannelNotices } from '@/lib/app/inbox/notices';
import { blank, filled, transform } from '@/lib/helpers';
import {
    InboxFeedMode,
    InboxPostsFilter,
    InboxTab,
    InboxView,
    type InboxChannel,
    type InboxPageProps,
    type InboxPostConversation,
    type InboxDirectConversation,
} from '@/types/app/inbox';

const props = defineProps<InboxPageProps>();

const [DefineNotices, ReuseNotices] = createReusableTemplate<{
    noticesClass: string;
}>();

const isPostView = computed(() => props.view === InboxView.Post);

const isMentionsTab = computed(() => props.filters.tab === InboxTab.Mentions);

const isMessagesView = computed(() => props.view === InboxView.Messages);

const scopedChannelIds = computed((): string[] =>
    channelIdsInScope(props.filters),
);

const selectedPlatform = computed(() =>
    scopePlatform(props.inboxChannels, scopedChannelIds.value),
);

const isReviewOnlyScope = computed(() =>
    isReviewOnly(props.inboxChannels, scopedChannelIds.value),
);

/** By post and List only exist for comments. */
const showsViewToggle = computed((): boolean => {
    if (isMentionsTab.value) {
        return false;
    }

    if (isMessagesView.value) {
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

const syncErrors = useInboxSyncErrors();

const channelNotices = computed(() =>
    inboxChannelNotices(
        {
            channels: props.inboxChannels,
            tab: props.filters.tab,
            view: props.view,
        },
        syncErrors.isDismissed,
    ),
);

const hasNotices = computed((): boolean => filled(channelNotices.value));

const directMessageList = computed(() =>
    transform(props.directMessages, ({ data }) => data, []),
);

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

const conversationList = computed(() =>
    withOpenConversation(
        transform(props.conversations, ({ data }) => data, []),
        props.conversation,
        directMessageList.value,
    ),
);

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

const {
    isDesktop,
    showsConversationOnMobile,
    isPostsPanelOpen,
    isConversationVisible,
    showConversationList,
    showMessagesConversationOnMobile,
    revealConversationOnMobile,
    togglePostsPanel,
} = useInboxPanels({
    view: () => props.view,
    filters: () => props.filters,
    initiallyShowsConversation: props.isConversationOpened,
});

const { isApplyingFilters, changeFilters, resetFilters, changePostsFilter } =
    useInboxFilterChanges({
        view: () => props.view,
        filters: () => props.filters,
        channels: () => props.inboxChannels,
    });

const busyClass = computed((): string => {
    if (isApplyingFilters.value) {
        return 'pointer-events-none opacity-60';
    }

    return '';
});

const postList = useTemplateRef<InstanceType<typeof InboxPostList>>('postList');

const loadMoreConversations = (onLoaded: () => void): void => {
    postList.value?.loadMore(onLoaded);
};

const {
    selectConversation,
    hasPreviousConversation,
    hasNextConversation,
    selectPreviousConversation,
    selectNextConversation,
} = useInboxConversationNavigation({
    view: () => props.view,
    filters: () => props.filters,
    conversation: () => props.conversation,
    conversations: () => conversationList.value,
    loadMoreConversations,
    onSelect: showMessagesConversationOnMobile,
    onOpened: revealConversationOnMobile,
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

const isAllPosts = computed(() => props.filters.posts === InboxPostsFilter.All);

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

const feedAnsweredRecentlyCount = computed((): number => {
    if (!filled(props.answeredRecentlyCount)) {
        return 0;
    }

    return props.answeredRecentlyCount;
});

const conversationKey = computed((): string => {
    if (!filled(props.conversation)) {
        return '';
    }

    return postCardKey(props.conversation);
});
</script>

<template>
    <Head :title="$t('inbox.title')" />

    <AppLayout full-width>
        <template #header>
            <InboxPageTitle
                :has-inbox-channels="hasInboxChannels"
                :inbox-score="inboxScore"
                :channels="inboxChannels"
                :channel-ids="scopedChannelIds"
            />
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
                        :answered-recently-count="feedAnsweredRecentlyCount"
                        :open-count="feedOpenCount"
                        :mode="feedMode"
                        :platform="selectedPlatform"
                    />
                </div>
            </div>
        </div>
    </AppLayout>
</template>
