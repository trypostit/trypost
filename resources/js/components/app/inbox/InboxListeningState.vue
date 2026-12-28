<script setup lang="ts">
import { computed } from 'vue';

import EmptyState from '@/components/app/EmptyState.vue';
import InboxListeningIllustration from '@/components/app/inbox/InboxListeningIllustration.vue';
import { blank, filled } from '@/lib/helpers';
import type { InboxChannel, InboxTab } from '@/types/app/inbox';

const props = defineProps<{
    channels: InboxChannel[];
    backfillDays: number;
    tab: InboxTab;
}>();

type CopyKeys = { title: string; description: string };

const LISTENING_KEYS: Record<InboxTab, CopyKeys> = {
    comments: {
        title: 'inbox.listening.title',
        description: 'inbox.listening.description',
    },
    mentions: {
        title: 'inbox.mentions.listening_title',
        description: 'inbox.mentions.listening_description',
    },
    messages: {
        title: 'inbox.direct_messages.listening_title',
        description: 'inbox.direct_messages.listening_description',
    },
};

const RECONNECT_KEYS: Record<InboxTab, CopyKeys> = {
    comments: {
        title: 'inbox.listening.waiting_title',
        description: 'inbox.listening.waiting_description',
    },
    mentions: {
        title: 'inbox.mentions.waiting_title',
        description: 'inbox.mentions.waiting_description',
    },
    messages: {
        title: 'inbox.direct_messages.waiting_title',
        description: 'inbox.direct_messages.waiting_description',
    },
};

const REVIEW_KEYS: CopyKeys = {
    title: 'inbox.listening.reviews_title',
    description: 'inbox.listening.reviews_description',
};

const REVIEW_RECONNECT_KEYS: CopyKeys = {
    title: 'inbox.listening.reviews_waiting_title',
    description: 'inbox.listening.reviews_waiting_description',
};

/**
 * Comments on channels that only have reviews (Google Business Profile):
 * nothing there is posted to get people talking, so the state speaks of reviews.
 */
const hasOnlyReviews = (channel: InboxChannel): boolean => {
    if (!channel.kinds.includes('review')) {
        return false;
    }

    return !channel.kinds.includes('comment');
};

const isReviewsOnly = computed((): boolean => {
    if (props.tab !== 'comments') {
        return false;
    }

    if (blank(props.channels)) {
        return false;
    }

    return props.channels.every(hasOnlyReviews);
});

const listensForMentions = (channel: InboxChannel): boolean => {
    if (!filled(channel.mentions)) {
        return false;
    }

    return channel.mentions.has_access;
};

const listensForMessages = (channel: InboxChannel): boolean => {
    if (!filled(channel.direct_messages)) {
        return false;
    }

    return channel.direct_messages.has_access;
};

const isListened = (channel: InboxChannel): boolean => {
    if (!channel.has_inbox_comment_access || !channel.is_connected) {
        return false;
    }

    if (props.tab === 'mentions' && !listensForMentions(channel)) {
        return false;
    }

    if (props.tab === 'messages' && !listensForMessages(channel)) {
        return false;
    }

    return true;
};

const isListening = computed((): boolean => props.channels.some(isListened));

const copyKeys = computed((): CopyKeys => {
    if (isReviewsOnly.value && isListening.value) {
        return REVIEW_KEYS;
    }

    if (isReviewsOnly.value) {
        return REVIEW_RECONNECT_KEYS;
    }

    if (isListening.value) {
        return LISTENING_KEYS[props.tab];
    }

    return RECONNECT_KEYS[props.tab];
});

const testId = computed((): string => {
    if (isListening.value) {
        return 'inbox-listening';
    }

    return 'inbox-listening-reconnect';
});
</script>

<template>
    <EmptyState
        :title="$t(copyKeys.title)"
        :description="$t(copyKeys.description, { days: String(backfillDays) })"
        description-class="min-h-10.5"
        :data-testid="testId"
    >
        <template #illustration>
            <InboxListeningIllustration :tab="tab" />
        </template>
    </EmptyState>
</template>
