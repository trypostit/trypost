import { router, usePage } from '@inertiajs/vue3';
import { toRaw } from 'vue';

import type { InboxFilters, InboxMessage, InboxPageProp, InboxScrollProp } from '@/types/app/inbox';

/** A prop of the inbox page, or the shared sidebar counts it reloads with them. */
export type InboxReloadProp = InboxPageProp | 'inboxCounts';

export const INBOX_RELOAD_KEYS: InboxReloadProp[] = [
    'conversations',
    'conversation',
    'conversationMessages',
    'directMessages',
    'messages',
    'inboxCounts',
    'inboxChannels',
    'answeredRecentlyCount',
    'tabCounts',
    'hasConversations',
    'inboxScore',
];

export const INBOX_SCROLL_KEYS: InboxPageProp[] = ['conversations', 'messages', 'directMessages'];

/** Leaving the open post (another post, tab or filters) also starts its comments over. */
export const INBOX_NAVIGATION_SCROLL_KEYS: InboxPageProp[] = [...INBOX_SCROLL_KEYS, 'conversationMessages'];

/**
 * Every prop of the inbox page. Inertia sends `reset` keys as partial data, so a
 * filter visit that resets the scroll lists must ask for the whole page too, or
 * the filters, view and counts keep their old values.
 */
export const INBOX_PAGE_KEYS: InboxReloadProp[] = [
    ...INBOX_RELOAD_KEYS,
    'view',
    'filters',
    'isConversationOpened',
    'mentionNetworks',
    'filterChannels',
    'hasInboxChannels',
    'showsReorderHint',
    'backfillDays',
    'canReply',
];

const OPEN_CONVERSATION_KEYS: InboxReloadProp[] = ['conversation', 'conversationMessages', 'directMessages'];

export const INBOX_COUNT_KEYS: InboxReloadProp[] = [
    'inboxCounts',
    'inboxChannels',
    'tabCounts',
    'answeredRecentlyCount',
    'hasConversations',
];

/**
 * A reload of every list from its first page, so a row the filters no longer
 * match leaves and new rows land in sort order. Only bulk resolves and an
 * explicit reorder start the lists over; the open post or conversation is left
 * out while one is open (the index route would pick its default one again) and
 * read again by name with `reloadOpenConversation`.
 */
const withoutOpenConversation = <Key extends InboxReloadProp>(keys: Key[]): Key[] =>
    keys.filter((key) => !OPEN_CONVERSATION_KEYS.includes(key));

export const inboxReloadOptions = (conversationId: string | null) => {
    if (conversationId) {
        return {
            only: withoutOpenConversation(INBOX_RELOAD_KEYS),
            reset: withoutOpenConversation(INBOX_SCROLL_KEYS),
        };
    }

    return { only: INBOX_RELOAD_KEYS, reset: INBOX_SCROLL_KEYS };
};

const cancelTokens: Record<string, { cancel: () => void }> = {};

/** Cancels the previous reload of the same kind, so an older response never lands after a newer one. */
export const latestOnly = (key: string) => ({
    onCancelToken: (token: { cancel: () => void }) => {
        cancelTokens[key]?.cancel();
        cancelTokens[key] = token;
    },
});

const openConversationId = (): string | null =>
    (usePage().props.conversation as { id: string } | null)?.id ?? null;

export const reloadInboxCounts = (): void => {
    router.reload({ only: INBOX_COUNT_KEYS, ...latestOnly('counts') });
};

const listMessage = (messageId: string): InboxMessage | null =>
    toRaw((usePage().props.messages as InboxScrollProp<InboxMessage> | null)?.data.find((message) => message.id === messageId) ?? null);

/**
 * Reads the List view page holding `messageId` again, in place: the cards merge
 * by id, so the one acted on updates wherever the user scrolled to and every
 * other loaded page stays. Under a status filter, a card that did not come back
 * no longer matches it and leaves the list.
 */
export const reloadListMessage = (messageId: string): void => {
    const before = listMessage(messageId);

    router.reload({
        only: ['messages'],
        data: { list_around: messageId },
        preserveUrl: true,
        ...latestOnly('messages'),
        onSuccess: (page) => {
            const isFiltered = (page.props.filters as InboxFilters | undefined)?.status !== 'all';

            if (before && isFiltered && listMessage(messageId) === before) {
                router.replaceProp('messages.data', (messages: InboxMessage[]) =>
                    messages.filter((message) => message.id !== messageId),
                );
            }
        },
    });
};

interface InboxWriteCallbacks {
    onStart?: () => void;
    onSuccess?: () => void;
    onError?: (errors: Record<string, string>) => void;
    onFinish?: () => void;
}

/**
 * The options of a reply, retry, resolve or message. It runs async, so the
 * next click (another post, the next comment, a filter) never cancels it half
 * way, and it reads only the counts: the post, conversation or List page acted
 * on is read again in place afterwards, so no list starts over from page 1. A
 * response for a page the user already left is not applied there, so the counts
 * are read again for the page they are on.
 */
export const inboxWriteOptions = (
    messageId: string | null,
    callbacks: InboxWriteCallbacks = {},
) => {
    const startedOn = usePage().url;
    const conversationId = openConversationId();

    return {
        async: true,
        preserveScroll: true,
        preserveState: true,
        preserveUrl: true,
        only: INBOX_COUNT_KEYS,
        onStart: callbacks.onStart,
        onError: callbacks.onError,
        onFinish: callbacks.onFinish,
        onSuccess: () => {
            callbacks.onSuccess?.();

            if (usePage().url !== startedOn) {
                reloadInboxCounts();
            }

            if (conversationId) {
                if (openConversationId() === conversationId) {
                    reloadOpenConversation(conversationId, messageId);
                }

                return;
            }

            if (messageId && usePage().props.messages) {
                reloadListMessage(messageId);
            }
        },
    };
};

/**
 * Reads the open post or conversation again, named by `open_conversation` so
 * the index route keeps it instead of picking its default one: its first page
 * (new comments land on top), then, for an action on a comment, the page
 * holding `aroundMessageId` so its card updates in place wherever the user
 * scrolled to (the comments merge by id). Direct messages merge their newest
 * page by id, so older pages the user loaded stay. If the conversation is gone
 * and another comes back, its comments replace the old ones.
 */
export const reloadOpenConversation = (
    conversationId: string,
    aroundMessageId: string | null = null,
): void => {
    router.reload({
        only: ['conversation', 'conversationMessages', 'directMessages'],
        data: { open_conversation: conversationId },
        preserveUrl: true,
        ...latestOnly('conversation'),
        onSuccess: (page) => {
            const returned = (page.props.conversation as { id: string } | null)?.id ?? null;

            if (returned && returned !== conversationId) {
                router.reload({
                    only: ['conversationMessages', 'directMessages'],
                    reset: ['conversationMessages', 'directMessages'],
                    data: { open_conversation: returned },
                    preserveUrl: true,
                    ...latestOnly('conversation'),
                });

                return;
            }

            if (aroundMessageId && page.props.conversationMessages) {
                router.reload({
                    only: ['conversationMessages'],
                    data: { open_conversation: conversationId, conversation_around: aroundMessageId },
                    preserveUrl: true,
                    ...latestOnly('conversation'),
                });
            }
        },
    });
};

/** Every list and count again, and the open post or conversation by name. */
export const reloadInbox = (conversationId: string | null): void => {
    router.reload({
        ...inboxReloadOptions(conversationId),
        onSuccess: () => {
            if (conversationId) {
                reloadOpenConversation(conversationId);
            }
        },
    });
};
