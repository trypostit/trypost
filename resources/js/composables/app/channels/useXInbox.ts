import { router, useHttp } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, watch } from 'vue';
import { toast } from 'vue-sonner';

import { update } from '@/routes/app/channels/x-inbox';
import type { XInboxChannel } from '@/types/app/x-inbox';

export const useXInbox = (channel: () => XInboxChannel) => {
    const http = useHttp<{ enabled: boolean }>({
        enabled: channel().x_inbox_enabled,
    });
    const enabled = computed(() => http.enabled);
    const isSaving = computed(() => http.processing);

    watch(
        () => channel().x_inbox_enabled,
        (stored) => {
            if (isSaving.value) {
                return;
            }

            http.enabled = stored;
        },
    );

    /** Which reads a poll needs depends on the switch, so the server decides the balance notice again. */
    const reloadUnfunded = (): void => {
        router.reload({ only: ['xInboxReadsUnfunded'] });
    };

    const setEnabled = async (next: boolean): Promise<boolean> => {
        if (isSaving.value) {
            return false;
        }

        const previous = http.enabled;
        http.enabled = next;

        try {
            await http.put(update.url(channel().id));
            reloadUnfunded();

            return true;
        } catch {
            http.enabled = previous;
            toast.error(trans('channels.x_inbox.save_failed'));

            return false;
        }
    };

    return { enabled, isSaving, setEnabled };
};
