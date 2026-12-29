import { computed } from 'vue';

import { useHasPassed } from '@/composables/app/inbox/useHasPassed';
import { filled } from '@/lib/helpers';
import {
    type InboxChannel,
    type InboxDirectConversation,
    InboxReplyWindowState,
} from '@/types/app/inbox';

/** Whether a direct conversation can be answered now, and why not. */
export const useInboxReplyWindow = (options: {
    conversation: () => InboxDirectConversation;
    channel: () => InboxChannel | null;
}) => {
    const channelCanSendMessages = computed((): boolean => {
        const channel = options.channel();

        if (!filled(channel)) {
            return false;
        }

        if (!channel.is_connected) {
            return false;
        }

        if (!filled(channel.direct_messages)) {
            return false;
        }

        return channel.direct_messages.has_access;
    });

    const hasReplyWindowEnded = useHasPassed(
        () => options.conversation().reply_window_ends_at,
    );

    /** The server decides when the page loads; a window that runs out while the conversation is open closes here too. */
    const canSendMessage = computed((): boolean => {
        if (hasReplyWindowEnded.value) {
            return false;
        }

        return options.conversation().can_send_message;
    });

    /** Closed means the network's time to answer ran out (or the person never wrote); unavailable means the channel cannot send messages at all. */
    const replyWindowState = computed((): InboxReplyWindowState => {
        if (canSendMessage.value) {
            if (filled(options.conversation().reply_window_ends_at)) {
                return InboxReplyWindowState.Open;
            }

            return InboxReplyWindowState.None;
        }

        if (channelCanSendMessages.value) {
            return InboxReplyWindowState.Closed;
        }

        return InboxReplyWindowState.Unavailable;
    });

    const showsComposer = computed(
        () => replyWindowState.value !== InboxReplyWindowState.Unavailable,
    );

    /** A channel that cannot send messages is fixed by reconnecting it, with access to messages. */
    const reconnectChannel = computed((): InboxChannel | null => {
        if (showsComposer.value) {
            return null;
        }

        return options.channel();
    });

    return {
        canSendMessage,
        replyWindowState,
        showsComposer,
        reconnectChannel,
    };
};
