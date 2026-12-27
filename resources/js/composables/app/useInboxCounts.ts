import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

import type { InboxCounts } from '@/types/app/inbox';

/** The shared `inbox` prop is only sent to a workspace with the Inbox. */
export const useInboxCounts = () => {
    const page = usePage();

    const inboxCounts = computed((): InboxCounts | null => page.props.inbox ?? null);

    const hasInbox = computed((): boolean => Boolean(inboxCounts.value));

    const openCountOf = (channelId: string): number => {
        const counts = inboxCounts.value;

        if (!counts) {
            return 0;
        }

        return counts.channels[channelId] ?? 0;
    };

    return { inboxCounts, hasInbox, openCountOf };
};
