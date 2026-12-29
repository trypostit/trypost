import { router } from '@inertiajs/vue3';

import { createInboxDraftStore } from '@/lib/app/inbox/draftStore';
import { inboxMessageWriteOptions } from '@/lib/app/inbox/reload';
import { filled } from '@/lib/helpers';
import { retry as retryMessage } from '@/routes/app/inbox/messages';
import { store as storeReply } from '@/routes/app/inbox/replies';

const store = createInboxDraftStore();

const replyError = (validation: Record<string, string>): string | undefined => {
    if (filled(validation.text)) {
        return validation.text;
    }

    return validation.message;
};

export const useInboxReplies = () => {
    const { draftFor, updateDraft, isSending, errorFor } = store;

    const send = (
        messageId: string,
        prefill: string,
        onSent?: () => void,
    ): void => {
        if (isSending(messageId)) {
            return;
        }

        const text = draftFor(messageId, prefill);
        store.startSending(messageId);

        router.post(
            storeReply.url(messageId),
            { text },
            inboxMessageWriteOptions(messageId, {
                onSuccess: () => {
                    store.forgetDraft(messageId);
                    onSent?.();
                },
                onError: (validation) => {
                    store.fail(messageId, replyError(validation));
                },
                onFinish: () => {
                    store.finishSending(messageId);
                },
            }),
        );
    };

    const retry = (failedReplyId: string): void => {
        if (isSending(failedReplyId)) {
            return;
        }

        store.startSending(failedReplyId);

        router.post(
            retryMessage.url(failedReplyId),
            {},
            inboxMessageWriteOptions(failedReplyId, {
                onError: (validation) => {
                    store.fail(failedReplyId, validation.message);
                },
                onFinish: () => {
                    store.finishSending(failedReplyId);
                },
            }),
        );
    };

    return { draftFor, updateDraft, isSending, errorFor, send, retry };
};
