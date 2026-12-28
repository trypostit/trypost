import { router } from '@inertiajs/vue3';
import { useTimeoutFn } from '@vueuse/core';
import { onBeforeUnmount, ref } from 'vue';

import { useWorkspaceEcho } from '@/composables/app/echo/useWorkspaceEcho';
import debounce from '@/debounce';
import {
    reloadConversationRow,
    reloadInbox,
    reloadInboxCounts,
    reloadListConversation,
    reloadOpenConversation,
} from '@/lib/app/inbox/reload';
import { isInbound } from '@/lib/app/inbox/threads';
import { blank, filled } from '@/lib/helpers';
import {
    InboxConversationKind,
    type InboxFilters,
    type InboxListedConversation,
    type InboxMessage,
    InboxTab,
    InboxView,
} from '@/types/app/inbox';

interface InboxUpdatedEvent {
    conversation_id: string | null;
    kind?: InboxConversationKind | null;
    channel_id?: string | null;
    post_id?: string | null;
}

const TAB_KINDS: Record<InboxTab, InboxConversationKind[]> = {
    [InboxTab.Comments]: [
        InboxConversationKind.Comment,
        InboxConversationKind.Review,
    ],
    [InboxTab.Mentions]: [InboxConversationKind.Mention],
    [InboxTab.Messages]: [InboxConversationKind.DirectMessage],
};

const isChannelOnScreen = (
    channelId: string,
    filters: InboxFilters,
): boolean => {
    if (filled(filters.channel) && filters.channel !== channelId) {
        return false;
    }

    if (blank(filters.channels)) {
        return true;
    }

    return filters.channels.includes(channelId);
};

const isOnScreen = (
    payload: InboxUpdatedEvent,
    filters: InboxFilters,
): boolean => {
    if (payload.kind && !TAB_KINDS[filters.tab].includes(payload.kind)) {
        return false;
    }

    if (!filled(payload.channel_id)) {
        return true;
    }

    return isChannelOnScreen(payload.channel_id, filters);
};

const RELOAD_DELAY_MS = 1000;

/** A steady stream of news still reloads this often, instead of waiting for a pause that never comes. */
const RELOAD_MAX_WAIT_MS = 4000;

const inboundIds = (threads: InboxMessage[]): Set<string> =>
    new Set(
        threads
            .flatMap((root) => [root, ...(root.thread ?? [])])
            .filter(isInbound)
            .map((message) => message.id),
    );

/**
 * Real-time inbox updates: the screen follows what arrived without a click.
 * A conversation that changed has its row read again and placed in the list
 * (on top when the sort shows the newest first, joining it when it was not
 * loaded), the open post or conversation gets its new messages, and the counts
 * on the tabs and the sidebar are read again. No list starts over, so the
 * pages the user scrolled to stay. Bursts are merged into one reload.
 */
export const useInboxRealtime = (options: {
    view: () => InboxView;
    conversation: () => InboxListedConversation | null;
    messages: () => InboxMessage[];
    filters: () => InboxFilters;
}) => {
    const newMessageIds = ref<string[]>([]);

    let needsOpenConversationReload = false;
    let needsFullReload = false;
    const pendingRows = new Map<string, string | null>();

    const openConversationQuery = (
        openId: string | null,
    ): Record<string, string> => {
        if (filled(openId)) {
            return { open_conversation: openId };
        }

        return {};
    };

    /** A post nobody had commented on has no conversation yet: the page's own ?post= reads it again. */
    const reloadSelectedPost = (openId: string | null): void => {
        const known = inboundIds(options.messages());

        router.reload({
            only: ['conversation', 'conversationMessages'],
            data: openConversationQuery(openId),
            preserveUrl: true,
            onSuccess: (page) => {
                const returned =
                    (page.props.conversation as { id: string } | null)?.id ??
                    null;

                if (returned && returned !== openId) {
                    router.reload({
                        only: ['conversationMessages', 'directMessages'],
                        reset: ['conversationMessages', 'directMessages'],
                        data: { open_conversation: returned },
                        preserveUrl: true,
                    });

                    return;
                }

                const arrived = [...inboundIds(options.messages())].filter(
                    (id) => !known.has(id),
                );

                if (filled(arrived)) {
                    newMessageIds.value = [...newMessageIds.value, ...arrived];
                }
            },
        });
    };

    const isAboutOpenConversation = (payload: InboxUpdatedEvent): boolean => {
        const selected = options.conversation();

        if (!filled(selected)) {
            return false;
        }

        if (filled(selected.id)) {
            return payload.conversation_id === selected.id;
        }

        if (blank(selected.post_id)) {
            return false;
        }

        return payload.post_id === selected.post_id;
    };

    const reloadOpenConversationOfView = (
        view: InboxView,
        openId: string | null,
    ): void => {
        if (view === InboxView.Post) {
            reloadSelectedPost(openId);

            return;
        }

        if (view === InboxView.Messages && openId) {
            reloadOpenConversation(openId);
        }
    };

    const reloadRow = (
        view: InboxView,
        conversationId: string,
        postId: string | null,
    ): void => {
        if (view === InboxView.List) {
            reloadListConversation(conversationId);

            return;
        }

        reloadConversationRow(conversationId, postId);
    };

    const flush = (): void => {
        flushAfterPause.cancel();
        flushOverdue.stop();

        const view = options.view();
        const full = needsFullReload;
        const selected = needsOpenConversationReload;
        const rows = [...pendingRows];
        needsFullReload = false;
        needsOpenConversationReload = false;
        pendingRows.clear();

        const openId = options.conversation()?.id ?? null;

        if (full) {
            reloadInbox();

            return;
        }

        reloadInboxCounts();

        if (selected) {
            reloadOpenConversationOfView(view, openId);
        }

        rows.forEach(([conversationId, postId]) =>
            reloadRow(view, conversationId, postId),
        );
    };

    const flushAfterPause = debounce(flush, RELOAD_DELAY_MS);
    const flushOverdue = useTimeoutFn(flush, RELOAD_MAX_WAIT_MS, {
        immediate: false,
    });

    const scheduleFlush = (): void => {
        flushAfterPause();

        if (!flushOverdue.isPending.value) {
            flushOverdue.start();
        }
    };

    useWorkspaceEcho<InboxUpdatedEvent>('.inbox.updated', (payload) => {
        if (!filled(payload.conversation_id)) {
            needsFullReload = true;
        } else if (isOnScreen(payload, options.filters())) {
            needsOpenConversationReload ||= isAboutOpenConversation(payload);
            pendingRows.set(payload.conversation_id, payload.post_id ?? null);
        }

        scheduleFlush();
    });

    onBeforeUnmount(() => flushAfterPause.cancel());

    const forgetNewComments = (): void => {
        newMessageIds.value = [];
    };

    return {
        newMessageIds,
        forgetNewComments,
    };
};
