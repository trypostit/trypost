<script setup lang="ts">
import { InfiniteScroll } from '@inertiajs/vue3';
import { IconArrowUp, IconMessageCircle } from '@tabler/icons-vue';
import { computed } from 'vue';

import EmptyState from '@/components/app/EmptyState.vue';
import InboxCommentCard from '@/components/app/inbox/InboxCommentCard.vue';
import InboxStatusLine from '@/components/app/inbox/InboxStatusLine.vue';
import InboxSubjectCard from '@/components/app/inbox/InboxSubjectCard.vue';
import { TableLoadMore } from '@/components/ui/table';
import { useInboxReplyTarget } from '@/composables/app/inbox/useInboxReplyTarget';
import {
    answeredCount,
    byCreatedAt,
    type InboxCommentThread,
    threadFromTree,
} from '@/lib/app/inbox/threads';
import { filled } from '@/lib/helpers';
import {
    InboxConversationKind,
    type InboxChannel,
    type InboxMessage,
    type InboxPostConversation,
    type InboxThreadConversation,
} from '@/types/app/inbox';

const props = withDefaults(
    defineProps<{
        conversation: InboxPostConversation;
        threads: InboxMessage[];
        channel: InboxChannel | null;
        canReply: boolean;
        newMessageIds?: string[];
        hidesStatusLineOnMobile?: boolean;
    }>(),
    { newMessageIds: () => [], hidesStatusLineOnMobile: false },
);

/** Newest thread first, as the server pages them; a reload merges new threads in by id, so the order is kept here. */
const newestThreadFirst = (
    a: InboxCommentThread,
    b: InboxCommentThread,
): number => {
    const byDate = byCreatedAt(b.root, a.root);

    if (byDate !== 0) {
        return byDate;
    }

    return b.root.id.localeCompare(a.root.id);
};

const threads = computed(() =>
    props.threads.map(threadFromTree).sort(newestThreadFirst),
);
const platform = computed(() => props.conversation.channel.platform);

const isCommented = (
    conversation: InboxPostConversation,
): conversation is InboxThreadConversation => filled(conversation.id);

const threadConversation = computed((): InboxThreadConversation | null => {
    if (!isCommented(props.conversation)) {
        return null;
    }

    return props.conversation;
});

/** A post from "Show all posts" nobody has commented on yet. */
const hasNoComments = computed(() => !isCommented(props.conversation));

const isReview = computed(
    () => props.conversation.kind === InboxConversationKind.Review,
);

const answeredTotal = computed(() => answeredCount(props.conversation));

const { replyTargetId, hasChosenTarget, chooseReplyTarget, moveTarget } =
    useInboxReplyTarget(threads);

/** Threads are newest first, so the divider goes under the last thread holding a comment that just arrived. */
const dividerAfterIndex = computed(() => {
    const fresh = new Set(props.newMessageIds);

    if (fresh.size === 0) {
        return -1;
    }

    const last = threads.value.findLastIndex((thread) =>
        thread.messages.some((message) => fresh.has(message.id)),
    );

    if (last < threads.value.length - 1) {
        return last;
    }

    return -1;
});

const isDividerAfter = (index: number): boolean =>
    index === dividerAfterIndex.value;
</script>

<template>
    <div
        class="relative mx-auto flex w-full max-w-[757px] flex-col gap-4 pb-10"
        data-testid="inbox-conversation"
    >
        <InboxSubjectCard :conversation="conversation" />

        <EmptyState
            v-if="hasNoComments"
            :icon="IconMessageCircle"
            :title="$t('inbox.conversation.no_comments_title')"
            :description="$t('inbox.conversation.no_comments_description')"
            class="flex-none p-6"
            data-testid="inbox-post-no-comments"
        />

        <InboxStatusLine
            v-else-if="!isReview"
            :answered-count="answeredTotal"
            :total-count="conversation.inbound_count"
            :class="{ 'max-md:hidden': hidesStatusLineOnMobile }"
        />

        <InfiniteScroll
            v-if="!hasNoComments"
            data="conversationMessages"
            items-element="#inbox-conversation-items"
            :params="{ data: { open_conversation: conversation.id } }"
            preserve-url
        >
            <div
                id="inbox-conversation-items"
                class="flex flex-col gap-3"
                data-testid="inbox-conversation-items"
            >
                <template
                    v-for="(thread, index) in threads"
                    :key="thread.root.id"
                >
                    <InboxCommentCard
                        :thread="thread"
                        :conversation="threadConversation"
                        :platform="platform"
                        :channel="channel"
                        :can-reply="canReply"
                        :reply-target-id="replyTargetId"
                        :autofocus-reply="hasChosenTarget"
                        @select-reply-target="chooseReplyTarget"
                        @move-reply-target="moveTarget"
                    />
                    <div
                        v-if="isDividerAfter(index)"
                        class="flex h-4.5 items-center gap-1 text-xs leading-4.5 font-medium text-primary-text"
                        role="separator"
                        :aria-label="$t('inbox.conversation.new_divider')"
                        data-testid="inbox-new-comments-divider"
                    >
                        <IconArrowUp
                            class="size-4 shrink-0"
                            aria-hidden="true"
                        />
                        <span class="shrink-0">{{
                            $t('inbox.conversation.new_divider')
                        }}</span>
                        <span
                            class="ms-1 h-0.5 flex-1 rounded-full bg-primary-text/60"
                            aria-hidden="true"
                        />
                    </div>
                </template>
            </div>
            <template #next="{ loading }">
                <TableLoadMore v-if="loading" />
            </template>
        </InfiniteScroll>
    </div>
</template>
