import { router } from '@inertiajs/vue3';
import { reactive } from 'vue';

import { toastFirstError } from '@/lib/app/inbox/errors';
import { inboxMessageWriteOptions } from '@/lib/app/inbox/reload';
import { destroy as destroyReply } from '@/routes/app/inbox/replies';

const deleting = reactive<Record<string, boolean>>({});

export const useInboxReplyDeletes = () => {
    const isDeleting = (messageId: string): boolean =>
        Boolean(deleting[messageId]);

    const deleteReply = (messageId: string): Promise<void> =>
        new Promise((resolve, reject) => {
            let deleted = false;

            deleting[messageId] = true;

            router.delete(
                destroyReply.url(messageId),
                inboxMessageWriteOptions(messageId, {
                    onSuccess: () => {
                        deleted = true;
                        resolve();
                    },
                    onError: toastFirstError,
                    onFinish: () => {
                        deleting[messageId] = false;

                        if (!deleted) {
                            reject();
                        }
                    },
                }),
            );
        });

    return { isDeleting, deleteReply };
};
