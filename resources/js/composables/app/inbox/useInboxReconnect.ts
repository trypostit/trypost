import { usePage } from '@inertiajs/vue3';

import { useNetworkConnect } from '@/composables/app/useNetworkConnect';
import type { SharedData } from '@/types';
import type { InboxChannel } from '@/types/app/inbox';

export const useInboxReconnect = () => {
    const page = usePage<SharedData>();
    const { startConnect } = useNetworkConnect(
        () => page.props.connectablePlatforms ?? [],
    );

    const reconnect = (channel: InboxChannel): void => {
        startConnect(channel.platform, channel.id);
    };

    return { reconnect };
};
