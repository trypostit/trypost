import { router } from '@inertiajs/vue3';
import { reactive } from 'vue';
import { toast } from 'vue-sonner';

import {
    inboxMessageWriteOptions,
    inboxReloadOptions,
    inboxWriteOptions,
} from '@/lib/app/inbox/reload';
import { filled } from '@/lib/helpers';
import {
    destroy as destroyResolution,
    store as storeResolution,
} from '@/routes/app/inbox/resolutions';
import {
    type InboxMessage,
    InboxResolveScope,
    InboxTab,
} from '@/types/app/inbox';

const pending = reactive<Record<string, boolean>>({});

const pendingCallbacks = (key: string) => ({
    onStart: () => {
        pending[key] = true;
    },
    onError: (errors: Record<string, string>) => {
        const message = Object.values(errors)[0];

        if (filled(message)) {
            toast.error(message);
        }
    },
    onFinish: () => {
        pending[key] = false;
    },
});

type BulkResolveScope = Exclude<
    InboxResolveScope,
    typeof InboxResolveScope.Message | typeof InboxResolveScope.Thread
>;

const resolutionVisitOptions = (
    scope: BulkResolveScope,
    callbacks: ReturnType<typeof pendingCallbacks>,
) => {
    if (scope === InboxResolveScope.Conversation) {
        return inboxWriteOptions(callbacks);
    }

    return {
        async: true,
        preserveScroll: true,
        preserveState: true,
        ...callbacks,
        ...inboxReloadOptions(),
    };
};

export const useInboxResolutions = () => {
    const isPending = (key: string): boolean => Boolean(pending[key]);

    const toggleResolved = (message: InboxMessage): void => {
        if (isPending(message.id)) {
            return;
        }

        if (filled(message.resolved_at)) {
            router.delete(
                destroyResolution.url(message.id),
                inboxMessageWriteOptions(
                    message.id,
                    pendingCallbacks(message.id),
                ),
            );

            return;
        }

        router.post(
            storeResolution.url(),
            { scope: InboxResolveScope.Thread, message_id: message.id },
            inboxMessageWriteOptions(message.id, pendingCallbacks(message.id)),
        );
    };

    /**
     * Resolving a whole conversation reads it again in place; resolving every
     * or every older message starts the lists over, since rows all over them
     * change at once.
     */
    const resolveMany = (
        scope: BulkResolveScope,
        target: {
            conversationId?: string;
            channelIds?: string[];
            tab?: InboxTab;
        } = {},
    ): void => {
        const key = `bulk-${scope}`;

        if (isPending(key)) {
            return;
        }

        const callbacks = pendingCallbacks(key);

        router.post(
            storeResolution.url(),
            {
                scope,
                conversation_id: target.conversationId ?? null,
                channels: target.channelIds ?? [],
                tab: target.tab ?? InboxTab.Comments,
            },
            resolutionVisitOptions(scope, callbacks),
        );
    };

    return { isPending, toggleResolved, resolveMany };
};
