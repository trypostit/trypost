<script setup lang="ts">
import { InfiniteScroll } from '@inertiajs/vue3';
import { computed, useTemplateRef } from 'vue';

import InboxDirectBubble from '@/components/app/inbox/InboxDirectBubble.vue';
import InboxDirectComposerBar from '@/components/app/inbox/InboxDirectComposerBar.vue';
import InboxDirectMessageHeader from '@/components/app/inbox/InboxDirectMessageHeader.vue';
import { TableLoadMore } from '@/components/ui/table';
import { useInboxReplyWindow } from '@/composables/app/inbox/useInboxReplyWindow';
import { useInboxStickToBottom } from '@/composables/app/inbox/useInboxStickToBottom';
import {
    directMessagesByDay,
    directMessagesOldestFirst,
    endsRun,
    participantName,
    startsRun,
} from '@/lib/app/inbox/directMessages';
import { isInbound } from '@/lib/app/inbox/threads';
import { filled } from '@/lib/helpers';
import type {
    InboxChannel,
    InboxDirectConversation,
    InboxDirectMessage,
} from '@/types/app/inbox';

const props = defineProps<{
    conversation: InboxDirectConversation;
    messages: InboxDirectMessage[];
    channel: InboxChannel | null;
    canReply: boolean;
}>();

const emit = defineEmits<{
    back: [];
}>();

const scroller = useTemplateRef<HTMLElement>('scroller');

const items = useTemplateRef<HTMLElement>('items');

/**
 * The day line sits inside its first message's row: Inertia keeps the place
 * when older messages load by anchoring on the first row on screen, and a row
 * of its own would never move, since older messages of that day go below it.
 */
const startsDay = (index: number): boolean => index === 0;

const { canSendMessage, showsComposer, reconnectChannel } = useInboxReplyWindow(
    {
        conversation: () => props.conversation,
        channel: () => props.channel,
    },
);

const { updatePinnedToBottom, scrollToBottom } = useInboxStickToBottom({
    scroller,
    items,
});

const shownParticipantName = computed((): string =>
    participantName(props.conversation),
);

const messagesOldestFirst = computed(() =>
    directMessagesOldestFirst(props.messages),
);

const messagesByDay = computed(() =>
    directMessagesByDay(messagesOldestFirst.value),
);

const latestInboundMessage = computed((): InboxDirectMessage | null => {
    const message = messagesOldestFirst.value.findLast(isInbound);

    if (!filled(message)) {
        return null;
    }

    return message;
});

const olderMessagesParams = computed(() => ({
    data: { open_conversation: props.conversation.id },
}));

const showsComposerBar = computed((): boolean => {
    if (!props.canReply) {
        return false;
    }

    if (showsComposer.value) {
        return true;
    }

    return filled(reconnectChannel.value);
});

const canRetryMessage = (message: InboxDirectMessage): boolean => {
    if (!props.canReply) {
        return false;
    }

    if (!canSendMessage.value) {
        return false;
    }

    return message.can_retry;
};

const goBack = (): void => {
    emit('back');
};
</script>

<template>
    <div class="flex min-h-0 min-w-0 flex-1 flex-col md:py-4 md:ps-5 md:pe-8">
        <div
            class="flex min-h-0 w-full min-w-0 flex-1 flex-col md:overflow-hidden md:rounded-xl md:border md:border-border-strong"
            data-testid="inbox-direct-message-thread"
        >
            <InboxDirectMessageHeader
                :conversation="conversation"
                :latest-inbound-message="latestInboundMessage"
                :channel="channel"
                :can-reply="canReply"
                @back="goBack"
            />

            <div
                ref="scroller"
                class="min-h-0 w-full flex-1 overflow-y-auto overscroll-contain"
                data-testid="inbox-direct-message-messages"
                @scroll.passive="updatePinnedToBottom"
            >
                <InfiniteScroll
                    data="directMessages"
                    items-element="#inbox-direct-message-message-items"
                    :params="olderMessagesParams"
                    reverse
                    :auto-scroll="false"
                    preserve-url
                >
                    <div
                        id="inbox-direct-message-message-items"
                        ref="items"
                        class="flex flex-col px-4 pb-4"
                    >
                        <template
                            v-for="group in messagesByDay"
                            :key="group.day"
                        >
                            <div
                                v-for="(message, index) in group.messages"
                                :key="message.id"
                                class="flex min-w-0 flex-col"
                            >
                                <p
                                    v-if="startsDay(index)"
                                    class="mt-6 mb-2 text-center text-xs leading-4.5 font-medium text-muted-foreground"
                                    role="separator"
                                >
                                    {{ group.day }}
                                </p>
                                <InboxDirectBubble
                                    :message="message"
                                    :starts-run="
                                        startsRun(group.messages, index)
                                    "
                                    :ends-run="endsRun(group.messages, index)"
                                    :platform="conversation.channel.platform"
                                    :participant-name="shownParticipantName"
                                    :can-retry="canRetryMessage(message)"
                                />
                            </div>
                        </template>
                    </div>
                    <template #next="{ loading }">
                        <TableLoadMore v-if="loading" />
                    </template>
                </InfiniteScroll>
            </div>

            <InboxDirectComposerBar
                v-if="showsComposerBar"
                :conversation="conversation"
                :channel="channel"
                @sent="scrollToBottom"
            />
        </div>
    </div>
</template>
