import { usePage } from '@inertiajs/vue3';

import { useNetworkConnect } from '@/composables/app/useNetworkConnect';
import type { InboxChannel } from '@/types/app/inbox';
import type { AvailablePlatform } from '@/types/app/social-account';

export const useInboxReconnect = () => {
    const page = usePage();
    const { startConnect } = useNetworkConnect(
        () => (page.props.connectablePlatforms as AvailablePlatform[]) ?? [],
    );

    const reconnect = (channel: InboxChannel): void => {
        startConnect(channel.platform, channel.id);
    };

    return { reconnect };
};
