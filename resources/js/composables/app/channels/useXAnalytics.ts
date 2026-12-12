import { router, useHttp } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';

import { update } from '@/routes/app/channels/x-analytics';

export const useXAnalytics = (
    channelId: () => string,
    initiallyEnabled: boolean,
) => {
    const enabled = ref(initiallyEnabled);
    const http = useHttp<{ enabled: boolean }>({ enabled: initiallyEnabled });
    const isSaving = computed(() => http.processing);

    const setEnabled = async (next: boolean): Promise<boolean> => {
        if (http.processing) {
            return false;
        }

        const previous = enabled.value;
        enabled.value = next;
        http.enabled = next;

        try {
            await http.put(update.url(channelId()));

            return true;
        } catch {
            enabled.value = previous;
            toast.error(trans('channels.x_analytics.save_failed'));

            return false;
        }
    };

    const enableAndReload = async (): Promise<void> => {
        if (await setEnabled(true)) {
            router.reload();
        }
    };

    return { enabled, isSaving, setEnabled, enableAndReload };
};
