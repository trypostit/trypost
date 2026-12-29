import { computed } from 'vue';

import { useInboxResolutions } from '@/composables/app/inbox/useInboxResolutions';
import { blank, filled } from '@/lib/helpers';
import {
    type InboxDirectConversation,
    type InboxDirectMessage,
    InboxResolveScope,
} from '@/types/app/inbox';

export const useDirectConversationResolve = (options: {
    conversation: () => InboxDirectConversation;
    latestInboundMessage: () => InboxDirectMessage | null;
}) => {
    const { resolveMany, toggleResolved, isPending, isBulkPending } =
        useInboxResolutions();

    /** The conversation reads as resolved only when its newest inbound message was, so Undo reopens the one the reader sees last. */
    const resolvedInbound = computed((): InboxDirectMessage | null => {
        const message = options.latestInboundMessage();

        if (!filled(message)) {
            return null;
        }

        if (blank(message.resolved_at)) {
            return null;
        }

        return message;
    });

    const isResolved = computed((): boolean => {
        if (options.conversation().open_count !== 0) {
            return false;
        }

        return filled(resolvedInbound.value);
    });

    const isResolvePending = computed((): boolean => {
        if (filled(resolvedInbound.value)) {
            return isPending(resolvedInbound.value.id);
        }

        return isBulkPending(InboxResolveScope.Conversation);
    });

    const toggleResolvedState = (): void => {
        if (!isResolved.value) {
            resolveMany(InboxResolveScope.Conversation, {
                conversationId: options.conversation().id,
            });

            return;
        }

        if (filled(resolvedInbound.value)) {
            toggleResolved(resolvedInbound.value);
        }
    };

    return { isResolved, isResolvePending, toggleResolvedState };
};
