import { router, useHttp } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';

import { update } from '@/routes/app/channels/x-analytics';
import type { XAnalyticsChannel } from '@/types/app/x-analytics';

export const useXAnalytics = (channel: () => XAnalyticsChannel) => {
    const http = useHttp<{ enabled: boolean }>({
        enabled: channel().analytics_enabled,
    });
    const isReloading = ref(false);
    const enabled = computed(() => http.enabled);

    const isSaving = computed((): boolean => {
        if (http.processing) {
            return true;
        }

        return isReloading.value;
    });

    watch(
        () => channel().analytics_enabled,
        (stored) => {
            if (isSaving.value) {
                return;
            }

            http.enabled = stored;
        },
    );

    const setEnabled = async (next: boolean): Promise<boolean> => {
        if (isSaving.value) {
            return false;
        }

        const previous = http.enabled;
        http.enabled = next;

        try {
            await http.put(update.url(channel().id));

            return true;
        } catch {
            http.enabled = previous;
            toast.error(trans('channels.x_analytics.save_failed'));

            return false;
        }
    };

    const applyStored = (): void => {
        http.enabled = channel().analytics_enabled;
    };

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
