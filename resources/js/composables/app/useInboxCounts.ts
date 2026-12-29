import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

import { filled } from '@/lib/helpers';
import type { InboxCounts } from '@/types/app/inbox';

/** The shared `inboxCounts` prop is only sent to a workspace with the Inbox. */
export const useInboxCounts = () => {
    const page = usePage();

    const inboxCounts = computed(
        (): InboxCounts | null => page.props.inboxCounts ?? null,
    );

    const openCountOf = (channelId: string): number => {
        const counts = inboxCounts.value;

        if (!filled(counts)) {
            return 0;
        }

        return counts.channels[channelId] ?? 0;
    };

    return { inboxCounts, openCountOf };
};
