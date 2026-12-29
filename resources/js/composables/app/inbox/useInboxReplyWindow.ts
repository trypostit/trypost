import { computed } from 'vue';

import { useHasPassed } from '@/composables/app/inbox/useHasPassed';
import { hasTabAccess } from '@/lib/app/inbox/channels';
import { filled } from '@/lib/helpers';
import {
    type InboxChannel,
    type InboxDirectConversation,
    InboxReplyWindowState,
    InboxTab,
} from '@/types/app/inbox';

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

        return hasTabAccess(channel, InboxTab.Messages);
    });

    const hasReplyWindowEnded = useHasPassed(
        () => options.conversation().reply_window_ends_at,
    );

    const hasReplyWindowEnd = computed(() =>
        filled(options.conversation().reply_window_ends_at),
    );

    /** The server decides when the page loads; a window that runs out while the conversation is open closes here too. */
    const canSendMessage = computed((): boolean => {
        if (hasReplyWindowEnded.value) {
            return false;
        }

        return options.conversation().can_send_message;
    });

    const closedWindowState = (): InboxReplyWindowState => {
        if (channelCanSendMessages.value) {
            return InboxReplyWindowState.Closed;
        }

        return InboxReplyWindowState.Unavailable;
    };

    /** Closed means the network's time to answer ran out (or the person never wrote); unavailable means the channel cannot send messages at all. */
    const replyWindowState = computed((): InboxReplyWindowState => {
        if (!canSendMessage.value) {
            return closedWindowState();
        }

        if (hasReplyWindowEnd.value) {
            return InboxReplyWindowState.Open;
        }

        return InboxReplyWindowState.None;
    });

    const showsComposer = computed(
        () => replyWindowState.value !== InboxReplyWindowState.Unavailable,
    );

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
