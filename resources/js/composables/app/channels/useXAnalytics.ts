import { router } from '@inertiajs/vue3';
import { ref } from 'vue';

import { useChannelSwitch } from '@/composables/app/channels/useChannelSwitch';
import { update } from '@/routes/app/channels/x-analytics';
import type { XAnalyticsChannel } from '@/types/app/x-analytics';

export const useXAnalytics = (channel: () => XAnalyticsChannel) => {
    const isReloading = ref(false);
    const { enabled, isSaving, setEnabled, applyStored } = useChannelSwitch(
        () => channel().analytics_enabled,
        () => update.url(channel().id),
        'channels.x_analytics.save_failed',
        isReloading,
    );

    const finishReloading = (): void => {
        isReloading.value = false;
    };

    const enableAndReload = async (): Promise<void> => {
        if (!(await setEnabled(true))) {
            return;
        }

        isReloading.value = true;
        router.reload({ onSuccess: applyStored, onFinish: finishReloading });
    };

    return { enabled, isSaving, setEnabled, enableAndReload };
};
