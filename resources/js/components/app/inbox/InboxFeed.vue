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
import { threadOf } from '@/lib/app/inbox/threads';
import type {
    InboxChannel,
    InboxConversation,
    InboxConversationKind,
    InboxMessage,
} from '@/types/app/inbox';

const props = withDefaults(
    defineProps<{
        messages: InboxMessage[];
        channels: InboxChannel[];
        canReply: boolean;
        answeredRecentlyCount: number;
        openCount: number;
        mode?: 'comments' | 'mentions';
        reviewsOnly?: boolean;
        platform?: string | null;
    }>(),
    { mode: 'comments', reviewsOnly: false, platform: null },
);

const isMentions = computed(() => props.mode === 'mentions');

const threads = computed(() => props.messages.map(threadOf));

const { replyTargetId, hasChosenTarget, targetMessage, moveTarget } =
    useInboxReplyTarget(threads);

const channelFor = (message: InboxMessage): InboxChannel | null =>
    props.channels.find(
        (channel) => channel.id === message.conversation?.channel.id,
    ) ?? null;

const platformFor = (message: InboxMessage): string =>
    message.conversation?.channel.platform ?? '';

/** A run of comments on the same post shows that post once, on its first card; a mention that is the post itself shows no separate post. */
const subjectFor = (index: number): InboxConversation | null => {
    const root = threads.value[index]?.root;
    const conversation = root?.conversation ?? null;
    const previous = threads.value[index - 1]?.root.conversation ?? null;

    if (!conversation || root?.is_subject) {
        return null;
    }

    if (conversation.id === previous?.id) {
        return null;
    }

    return conversation;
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

    if (props.reviewsOnly) {
        return 'inbox.feed.caught_up_description_reviews';
    }

    return 'inbox.feed.caught_up_description';
});

const repliedRecentlyKey = computed((): string => {
    if (props.reviewsOnly) {
        return 'inbox.feed.answered_recently_reviews';
    }

    return 'inbox.feed.answered_recently';
});

const kindOf = (message: InboxMessage): InboxConversationKind | null =>
    message.conversation?.kind ?? null;

const ratingOf = (message: InboxMessage): number | null =>
    message.conversation?.rating ?? null;
</script>

<template>
    <div
        class="mx-auto flex w-full max-w-[757px] flex-col gap-3 px-4 pt-6 pb-12 md:px-0"
        data-testid="inbox-feed"
    >
        <EmptyState
            v-if="isCaughtUp"
            :icon="IconCircleCheck"
            :title="$t('inbox.feed.caught_up_title')"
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
                    $tChoice(repliedRecentlyKey, answeredRecentlyCount, {
                        count: String(answeredRecentlyCount),
                    })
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
                    v-for="(thread, index) in threads"
                    :key="thread.root.id"
                    :thread="thread"
                    :platform="platformFor(thread.root)"
                    :channel="channelFor(thread.root)"
                    :can-reply="canReply"
                    :reply-target-id="replyTargetId"
                    :subject="subjectFor(index)"
                    :kind="kindOf(thread.root)"
                    :rating="ratingOf(thread.root)"
                    :autofocus-reply="hasChosenTarget"
                    @target="targetMessage"
                    @move="moveTarget"
                />
            </div>
            <template #next="{ loading }">
                <TableLoadMore v-if="loading" />
            </template>
        </InfiniteScroll>
    </div>
</template>
