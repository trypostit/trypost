import { router } from '@inertiajs/vue3';

import { createInboxDraftStore } from '@/lib/app/inbox/draftStore';
import { inboxWriteOptions } from '@/lib/app/inbox/reload';
import { filled } from '@/lib/helpers';
import { store as storeMessage } from '@/routes/app/inbox/conversations/messages';

const store = createInboxDraftStore();

const messageError = (
    validation: Record<string, string>,
): string | undefined => {
    if (filled(validation.text)) {
        return validation.text;
    }

    return validation.conversation;
};

export const useInboxDirectMessages = () => {
    const { draftFor, updateDraft, isSending, errorFor } = store;

    const send = (
        conversationId: string,
        prefill: string,
        onSent?: () => void,
    ): void => {
        if (isSending(conversationId)) {
            return;
        }

        const text = draftFor(conversationId, prefill);
        store.startSending(conversationId);

        router.post(
            storeMessage.url(conversationId),
            { text },
            inboxWriteOptions({
                onSuccess: () => {
                    store.forgetDraft(conversationId);
                    onSent?.();
                },
                onError: (validation) => {
                    store.fail(conversationId, messageError(validation));
                },
                onFinish: () => {
                    store.finishSending(conversationId);
                },
            }),
        );
    };

    return { draftFor, updateDraft, isSending, errorFor, send };
};
