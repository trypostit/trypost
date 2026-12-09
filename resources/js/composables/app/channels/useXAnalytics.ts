import { useHttp } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { ref } from 'vue';
import { toast } from 'vue-sonner';

import { update } from '@/routes/app/channels/x-analytics';

export const useXAnalytics = (
    channelId: () => string,
    initiallyEnabled: boolean,
) => {
    const enabled = ref(initiallyEnabled);
    const saving = ref(false);
    const http = useHttp<Record<string, any>>({});

    const setEnabled = async (next: boolean): Promise<boolean> => {
        if (saving.value) {
            return false;
        }

        const previous = enabled.value;
        enabled.value = next;
        saving.value = true;

        try {
            await http
                .transform(() => ({ enabled: next }))
                .put(update.url(channelId()));

            return true;
        } catch {
            enabled.value = previous;
            toast.error(trans('channels.x_analytics.save_failed'));

            return false;
        } finally {
            saving.value = false;
        }
    };

    return { enabled, saving, setEnabled };
};
