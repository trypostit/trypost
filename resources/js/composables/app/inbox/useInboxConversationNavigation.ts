import { router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

import {
    conversationUrl,
    inboxPostUrl,
    isSamePostCard,
} from '@/lib/app/inbox/filters';
import { filled } from '@/lib/helpers';
import {
    type InboxFilters,
    type InboxListedConversation,
    type InboxPageProp,
    InboxView,
} from '@/types/app/inbox';

type ConversationThreadProp = Extract<
    InboxPageProp,
    'directMessages' | 'conversationMessages'
>;

/** Opening a conversation from the list, and stepping to the one before or after it. */
export const useInboxConversationNavigation = (options: {
    view: () => InboxView;
    filters: () => InboxFilters;
    conversation: () => InboxListedConversation | null;
    conversations: () => InboxListedConversation[];
    loadMoreConversations: (onLoaded: () => void) => void;
    onSelect: () => void;
    onOpened: () => void;
}) => {
    const page = usePage();

    const openConversationProp = (): ConversationThreadProp => {
        if (options.view() === InboxView.Messages) {
            return 'directMessages';
        }

        return 'conversationMessages';
    };

    const inboxItemUrl = (conversation: InboxListedConversation): string => {
        if (filled(conversation.id)) {
            return conversationUrl(conversation.id, options.filters());
        }

        return inboxPostUrl(conversation.post_id ?? '', options.filters());
    };

    const selectConversation = (
        conversation: InboxListedConversation,
    ): void => {
        options.onSelect();

        if (isSamePostCard(conversation, options.conversation())) {
            options.onOpened();

            return;
        }

        const threadProp = openConversationProp();

        router.get(
            inboxItemUrl(conversation),
            {},
            {
                preserveState: true,
                preserveScroll: true,
                only: ['conversation', threadProp, 'isConversationOpened'],
                reset: [threadProp],
                onSuccess: options.onOpened,
            },
        );
    };

    const selectedIndex = computed(() =>
        options
            .conversations()
            .findIndex((item) => isSamePostCard(item, options.conversation())),
    );

    const hasMoreConversations = computed(() =>
        filled(page.scrollProps?.conversations?.nextPage),
    );

    const hasPreviousConversation = computed(() => selectedIndex.value > 0);

    const hasNextConversation = computed((): boolean => {
        if (selectedIndex.value === -1) {
            return false;
        }

        if (selectedIndex.value < options.conversations().length - 1) {
            return true;
        }

        return hasMoreConversations.value;
    });

    const selectAdjacentConversation = (direction: -1 | 1): void => {
        const target = selectedIndex.value + direction;
        const sibling = options.conversations()[target];

        if (filled(sibling)) {
            selectConversation(sibling);

            return;
        }

        if (direction === 1 && hasMoreConversations.value) {
            options.loadMoreConversations(() => {
                const loaded = options.conversations()[target];

                if (filled(loaded)) {
                    selectConversation(loaded);
                }
            });
        }
    };

    const selectPreviousConversation = (): void => {
        selectAdjacentConversation(-1);
    };

    const selectNextConversation = (): void => {
        selectAdjacentConversation(1);
    };

    return {
        selectConversation,
        hasPreviousConversation,
        hasNextConversation,
        selectPreviousConversation,
        selectNextConversation,
    };
};
