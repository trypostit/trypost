import { router, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

import {
    conversationUrl,
    inboxPostUrl,
    isSamePostCard,
    isUncommentedPost,
} from '@/lib/app/inbox/filters';
import { filled } from '@/lib/helpers';
import {
    type InboxFilters,
    type InboxListedConversation,
    type InboxPageProp,
    InboxView,
    ListStep,
} from '@/types/app/inbox';

type ConversationThreadProp = Extract<
    InboxPageProp,
    'directMessages' | 'conversationMessages'
>;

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
        if (isUncommentedPost(conversation)) {
            return inboxPostUrl(conversation.post_id, options.filters());
        }

        return conversationUrl(conversation.id, options.filters());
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

    const selectAdjacentConversation = (direction: ListStep): void => {
        const target = selectedIndex.value + direction;
        const sibling = options.conversations()[target];

        if (filled(sibling)) {
            selectConversation(sibling);

            return;
        }

        if (direction === ListStep.Next && hasMoreConversations.value) {
            options.loadMoreConversations(() => {
                const loaded = options.conversations()[target];

                if (filled(loaded)) {
                    selectConversation(loaded);
                }
            });
        }
    };

    const selectPreviousConversation = (): void => {
        selectAdjacentConversation(ListStep.Previous);
    };

    const selectNextConversation = (): void => {
        selectAdjacentConversation(ListStep.Next);
    };

    return {
        selectConversation,
        hasPreviousConversation,
        hasNextConversation,
        selectPreviousConversation,
        selectNextConversation,
    };
};
