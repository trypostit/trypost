import { isDirectConversation, isSamePostCard } from '@/lib/app/inbox/filters';
import { byCreatedAt } from '@/lib/app/inbox/threads';
import { filled } from '@/lib/helpers';
import type {
    InboxDirectConversation,
    InboxDirectMessage,
    InboxListedConversation,
    InboxMessage,
} from '@/types/app/inbox';

const newerMessage = <T extends InboxMessage>(
    newest: T | null,
    message: T,
): T => {
    if (!filled(newest)) {
        return message;
    }

    if (byCreatedAt(message, newest) > 0) {
        return message;
    }

    return newest;
};

const openLastMessage = (
    item: InboxDirectConversation,
    newestDirectMessage: InboxDirectMessage | null,
): InboxDirectMessage | null => {
    if (filled(newestDirectMessage)) {
        return newestDirectMessage;
    }

    if (filled(item.last_message)) {
        return item.last_message;
    }

    return null;
};

const openAnsweredCount = (
    item: InboxListedConversation,
    open: InboxListedConversation,
): number | undefined => {
    if (filled(open.answered_count)) {
        return open.answered_count;
    }

    return item.answered_count;
};

const withOpenConversationCounts = (
    item: InboxListedConversation,
    open: InboxListedConversation,
    newestDirectMessage: InboxDirectMessage | null,
): InboxListedConversation => {
    const numbers = {
        open_count: open.open_count,
        inbound_count: open.inbound_count,
        answered_count: openAnsweredCount(item, open),
        last_message_at: open.last_message_at,
        last_inbound_at: open.last_inbound_at,
    };

    if (isDirectConversation(item)) {
        return {
            ...item,
            ...numbers,
            last_message: openLastMessage(item, newestDirectMessage),
        };
    }

    return { ...item, ...numbers };
};

/**
 * The open post or conversation is read again after every action, so its card
 * takes those numbers at once, before its own row is read again.
 */
export const withOpenConversation = (
    conversations: InboxListedConversation[],
    open: InboxListedConversation | null,
    directMessages: InboxDirectMessage[],
): InboxListedConversation[] => {
    const newestDirectMessage =
        directMessages.reduce<InboxDirectMessage | null>(newerMessage, null);

    return conversations.map((item) => {
        if (filled(open) && isSamePostCard(item, open)) {
            return withOpenConversationCounts(item, open, newestDirectMessage);
        }

        return item;
    });
};
