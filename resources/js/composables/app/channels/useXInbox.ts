import { router } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { ref, watch } from 'vue';
import { toast } from 'vue-sonner';

import { update } from '@/routes/app/channels/x-inbox';
import type { XInboxChannel } from '@/types/app/x-inbox';

export const useXInbox = (channel: () => XInboxChannel) => {
    const enabled = ref(channel().x_inbox_enabled);
    const isSaving = ref(false);

    watch(
        () => channel().x_inbox_enabled,
        (stored) => {
            if (isSaving.value) {
                return;
            }

            enabled.value = stored;
        },
    );

    const setEnabled = (next: boolean): void => {
        if (isSaving.value) {
            return;
        }

        const previous = enabled.value;
        let saved = false;
        enabled.value = next;
        isSaving.value = true;

        router.put(
            update.url(channel().id),
            { enabled: next },
            {
                preserveScroll: true,
                preserveState: true,
                onSuccess: () => {
                    saved = true;
                },
                onFinish: () => {
                    isSaving.value = false;

                    if (saved) {
                        return;
                    }

                    enabled.value = previous;
                    toast.error(trans('channels.x_inbox.save_failed'));
                },
            },
        );
    };

    return { enabled, isSaving, setEnabled };
};
