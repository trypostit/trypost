import { router } from '@inertiajs/vue3';

import { useChannelSwitch } from '@/composables/app/channels/useChannelSwitch';
import { update } from '@/routes/app/channels/x-inbox';
import type { XInboxChannel } from '@/types/app/x-inbox';

export const useXInbox = (channel: () => XInboxChannel) => {
    const channelSwitch = useChannelSwitch(
        () => channel().x_inbox_enabled,
        () => update.url(channel().id),
        'channels.x_inbox.save_failed',
    );

    const reloadUnfunded = (): void => {
        router.reload({ only: ['xInboxUnfunded'] });
    };

    const setEnabled = async (next: boolean): Promise<void> => {
        if (!(await channelSwitch.setEnabled(next))) {
            return;
        }

        reloadUnfunded();
    };

    return {
        enabled: channelSwitch.enabled,
        isSaving: channelSwitch.isSaving,
        setEnabled,
    };
};
