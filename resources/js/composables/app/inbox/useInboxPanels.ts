import { computed, ref, watch } from 'vue';

import { useAtLeastBreakpoint } from '@/composables/useBreakpoint';
import { type InboxFilters, InboxView } from '@/types/app/inbox';

/** On a phone the list and the open conversation take turns on screen. */
export const useInboxPanels = (options: {
    view: () => InboxView;
    filters: () => InboxFilters;
    initiallyShowsConversation: boolean;
}) => {
    const isDesktop = useAtLeastBreakpoint('md');

    const showsConversationOnMobile = ref(options.initiallyShowsConversation);

    const isPostsPanelOpen = ref(false);

    watch(
        () => [options.view(), JSON.stringify(options.filters())] as const,
        () => {
            showsConversationOnMobile.value = false;
        },
    );

    const showConversationList = (): void => {
        showsConversationOnMobile.value = false;
    };

    const showMessagesConversationOnMobile = (): void => {
        if (options.view() === InboxView.Messages) {
            showsConversationOnMobile.value = true;
        }
    };

    /** Picking a post shows its conversation in place of the posts list. */
    const revealConversationOnMobile = (): void => {
        if (isDesktop.value) {
            return;
        }

        isPostsPanelOpen.value = false;
    };

    const togglePostsPanel = (): void => {
        isPostsPanelOpen.value = !isPostsPanelOpen.value;
    };

    /** "Resolve this conversation" only targets a conversation the user can see. */
    const isConversationVisible = computed((): boolean => {
        if (options.view() === InboxView.Post) {
            return true;
        }

        if (options.view() !== InboxView.Messages) {
            return false;
        }

        if (isDesktop.value) {
            return true;
        }

        return showsConversationOnMobile.value;
    });

    return {
        isDesktop,
        showsConversationOnMobile,
        isPostsPanelOpen,
        isConversationVisible,
        showConversationList,
        showMessagesConversationOnMobile,
        revealConversationOnMobile,
        togglePostsPanel,
    };
};
