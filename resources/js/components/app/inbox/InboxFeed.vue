<script setup lang="ts">
import { InfiniteScroll } from '@inertiajs/vue3';
import { IconChartBar, IconCircleCheck } from '@tabler/icons-vue';
import { computed } from 'vue';

import EmptyState from '@/components/app/EmptyState.vue';
import InboxCommentCard from '@/components/app/inbox/InboxCommentCard.vue';
import PlatformLogo from '@/components/PlatformLogo.vue';
import { TableLoadMore } from '@/components/ui/table';
import { useInboxReplyTarget } from '@/composables/app/inbox/useInboxReplyTarget';
import { getPlatformLabel } from '@/composables/usePlatformLogo';
import { threadFromTree } from '@/lib/app/inbox/threads';
import { filled } from '@/lib/helpers';
import {
    InboxConversationKind,
    InboxFeedMode,
    type InboxChannel,
    type InboxMessage,
    type InboxThreadConversation,
} from '@/types/app/inbox';
import type { PlatformValue } from '@/types/platform';
import type { TranslateChoice } from '@/types/translate';

const props = defineProps<{
    messages: InboxMessage[];
    channels: InboxChannel[];
    canReply: boolean;
    answeredRecentlyCount: number;
    openCount: number;
    mode: InboxFeedMode;
    platform: PlatformValue | null;
}>();

const isMentions = computed(() => props.mode === InboxFeedMode.Mentions);

const threads = computed(() => props.messages.map(threadFromTree));

const { replyTargetId, hasChosenTarget, chooseReplyTarget, moveTarget } =
    useInboxReplyTarget(threads);

const channelFor = (message: InboxMessage): InboxChannel | null =>
    props.channels.find(
        (channel) => channel.id === message.conversation?.channel.id,
    ) ?? null;

const conversationOf = (
    message: InboxMessage,
): InboxThreadConversation | null => {
    const conversation = message.conversation;

    if (!filled(conversation)) {
        return null;
    }

    if (conversation.kind === InboxConversationKind.DirectMessage) {
        return null;
    }

    return conversation;
};

const cards = computed(() =>
    threads.value.flatMap((thread) => {
        const conversation = conversationOf(thread.root);

        if (!filled(conversation)) {
            return [];
        }

        return [{ thread, conversation }];
    }),
);

/** A run of comments on the same post shows that post once, on its first card; a mention that is the post itself shows no separate post. */
const showsSubjectAt = (index: number): boolean => {
    const card = cards.value[index];
    const previous = cards.value[index - 1];

    if (card.thread.root.is_subject) {
        return false;
    }

    return card.conversation.id !== previous?.conversation.id;
};

/** Caught up means nothing open in the tab, not only on the loaded page. */
const isCaughtUp = computed(() => props.openCount === 0);

const showsRepliedRecently = computed((): boolean => {
    if (!isCaughtUp.value) {
        return false;
    }

    return !isMentions.value;
});

const caughtUpDescriptionKey = computed((): string => {
    if (isMentions.value) {
        return 'inbox.mentions.caught_up_description';
    }

    if (props.mode === InboxFeedMode.Reviews) {
        return 'inbox.list.caught_up_description_reviews';
    }

    return 'inbox.list.caught_up_description';
});

const repliedRecentlyKey = computed((): string => {
    if (props.mode === InboxFeedMode.Reviews) {
        return 'inbox.list.answered_recently_reviews';
    }

    return 'inbox.list.answered_recently';
});

const repliedRecentlyLabel = (translateChoice: TranslateChoice): string =>
    translateChoice(repliedRecentlyKey.value, props.answeredRecentlyCount, {
        count: String(props.answeredRecentlyCount),
    });
</script>

<template>
    <div
        class="mx-auto flex w-full max-w-[757px] flex-col gap-3 px-4 pt-6 pb-12 md:px-0"
        data-testid="inbox-feed"
    >
        <EmptyState
            v-if="isCaughtUp"
            :icon="IconCircleCheck"
            :title="$t('inbox.list.caught_up_title')"
            :description="$t(caughtUpDescriptionKey)"
            class="flex-none p-6"
            data-testid="inbox-caught-up"
        />

        <p
            v-if="showsRepliedRecently"
            class="flex items-center justify-between gap-3 px-1 text-xs leading-4.5 text-foreground"
            data-testid="inbox-replied-recently"
        >
            <span class="flex min-w-0 items-center gap-2">
                <IconChartBar class="size-4 shrink-0 text-muted-foreground" />
                <span class="truncate">{{
                    repliedRecentlyLabel($tChoice)
                }}</span>
            </span>
            <span
                v-if="platform"
                class="flex shrink-0 items-center gap-1 text-muted-foreground"
                data-testid="inbox-replied-includes"
            >
                <PlatformLogo
                    :platform="platform"
                    :size="14"
                    :title="null"
                    class="shrink-0"
                />
                {{
                    $t('inbox.conversation.includes_replies', {
                        network: getPlatformLabel(platform),
                    })
                }}
            </span>
        </p>

        <InfiniteScroll
            data="messages"
            items-element="#inbox-feed-items"
            preserve-url
        >
            <div id="inbox-feed-items" class="flex flex-col gap-3">
                <InboxCommentCard
                    v-for="(card, index) in cards"
                    :key="card.thread.root.id"
                    :thread="card.thread"
                    :platform="card.conversation.channel.platform"
                    :channel="channelFor(card.thread.root)"
                    :can-reply="canReply"
                    :reply-target-id="replyTargetId"
                    :conversation="card.conversation"
                    :shows-subject="showsSubjectAt(index)"
                    :autofocus-reply="hasChosenTarget"
                    @select-reply-target="chooseReplyTarget"
                    @move-reply-target="moveTarget"
                />
            </div>
            <template #next="{ loading }">
                <TableLoadMore v-if="loading" />
            </template>
        </InfiniteScroll>
    </div>
</template>
