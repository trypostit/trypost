import { router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import { toast } from 'vue-sonner';

import { inboxMessageWriteOptions } from '@/lib/app/inbox/reload';
import { filled } from '@/lib/helpers';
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
                    onError: (errors) => {
                        const message = Object.values(errors)[0];

                        if (filled(message)) {
                            toast.error(message);
                        }
                    },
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
