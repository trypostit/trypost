<script setup lang="ts">
import { computed } from 'vue';

import EmptyState from '@/components/app/EmptyState.vue';
import InboxListeningIllustration from '@/components/app/inbox/InboxListeningIllustration.vue';
import { useWorkspaceAbilities } from '@/composables/app/useWorkspaceAbilities';
import { blank, filled } from '@/lib/helpers';
import {
    InboxConversationKind,
    InboxTab,
    type InboxChannel,
} from '@/types/app/inbox';

const props = defineProps<{
    channels: InboxChannel[];
    backfillDays: number;
    tab: InboxTab;
}>();

type CopyKeys = { title: string; description: string };

const LISTENING_KEYS: Record<InboxTab, CopyKeys> = {
    [InboxTab.Comments]: {
        title: 'inbox.listening.title',
        description: 'inbox.listening.description',
    },
    [InboxTab.Mentions]: {
        title: 'inbox.mentions.listening_title',
        description: 'inbox.mentions.listening_description',
    },
    [InboxTab.Messages]: {
        title: 'inbox.direct_messages.listening_title',
        description: 'inbox.direct_messages.listening_description',
    },
};

const REVIEW_KEYS: CopyKeys = {
    title: 'inbox.listening.reviews_title',
    description: 'inbox.listening.reviews_description',
};

const RECONNECT_TITLE_KEYS: Record<InboxTab, string> = {
    [InboxTab.Comments]: 'inbox.listening.waiting_title',
    [InboxTab.Mentions]: 'inbox.mentions.waiting_title',
    [InboxTab.Messages]: 'inbox.direct_messages.waiting_title',
};

const REVIEW_RECONNECT_TITLE_KEY = 'inbox.listening.reviews_waiting_title';

const { canManageAccounts } = useWorkspaceAbilities();

const hasOnlyReviews = (channel: InboxChannel): boolean => {
    if (!channel.kinds.includes(InboxConversationKind.Review)) {
        return false;
    }

    return !channel.kinds.includes(InboxConversationKind.Comment);
};

const isReviewsOnly = computed((): boolean => {
    if (props.tab !== InboxTab.Comments) {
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

const listensForTab = (channel: InboxChannel): boolean => {
    if (props.tab === InboxTab.Mentions) {
        return listensForMentions(channel);
    }

    if (props.tab === InboxTab.Messages) {
        return listensForMessages(channel);
    }

    return true;
};

const isListened = (channel: InboxChannel): boolean => {
    if (!channel.has_inbox_comment_access) {
        return false;
    }

    if (!channel.is_connected) {
        return false;
    }

    return listensForTab(channel);
};

const isListening = computed((): boolean => props.channels.some(isListened));

const reconnectTitleKey = computed((): string => {
    if (isReviewsOnly.value) {
        return REVIEW_RECONNECT_TITLE_KEY;
    }

    return RECONNECT_TITLE_KEYS[props.tab];
});

const reconnectDescriptionKey = computed((): string => {
    if (canManageAccounts.value) {
        return 'inbox.listening.waiting_description';
    }

    return 'inbox.listening.waiting_member_description';
});

const listeningKeys = computed((): CopyKeys => {
    if (isReviewsOnly.value) {
        return REVIEW_KEYS;
    }

    return LISTENING_KEYS[props.tab];
});

const copyKeys = computed((): CopyKeys => {
    if (isListening.value) {
        return listeningKeys.value;
    }

    return {
        title: reconnectTitleKey.value,
        description: reconnectDescriptionKey.value,
    };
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
