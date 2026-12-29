import type { Page } from '@inertiajs/core';
import { router, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { toRaw } from 'vue';
import { toast } from 'vue-sonner';

import dayjs from '@/dayjs';
import { inboxFilterVisit, isSamePostCard } from '@/lib/app/inbox/filters';
import { blank, filled, transform } from '@/lib/helpers';
import type { SharedData } from '@/types';
import {
    type InboxFilters,
    type InboxListedConversation,
    type InboxMessage,
    type InboxPageProp,
    type InboxPageProps,
    InboxSort,
    InboxStatusFilter,
    type InboxView,
} from '@/types/app/inbox';

/** A prop of the inbox page, or the shared sidebar counts it reloads with them. */
type InboxReloadProp = InboxPageProp | 'inboxCounts';

const INBOX_RELOAD_KEYS: InboxReloadProp[] = [
    'conversations',
    'conversation',
    'conversationMessages',
    'directMessages',
    'messages',
    'inboxCounts',
    'inboxChannels',
    'answeredRecentlyCount',
    'visibleTabs',
    'hasConversations',
    'inboxScore',
];

const INBOX_SCROLL_KEYS: InboxPageProp[] = [
    'conversations',
    'messages',
    'directMessages',
];

/** Leaving the open post (another post, tab or filters) also starts its comments over. */
const INBOX_NAVIGATION_SCROLL_KEYS: InboxPageProp[] = [
    ...INBOX_SCROLL_KEYS,
    'conversationMessages',
];

/**
 * Every prop of the inbox page. Inertia sends `reset` keys as partial data, so a
 * filter visit that resets the scroll lists must ask for the whole page too, or
 * the filters, view and counts keep their old values.
 */
const INBOX_PAGE_KEYS: InboxReloadProp[] = [
    ...INBOX_RELOAD_KEYS,
    'view',
    'filters',
    'isConversationOpened',
    'mentionNetworks',
    'filterChannels',
    'hasInboxChannels',
    'backfillDays',
    'canReply',
];

const OPEN_CONVERSATION_KEYS: InboxReloadProp[] = [
    'conversation',
    'conversationMessages',
    'directMessages',
];

const INBOX_COUNT_KEYS: InboxReloadProp[] = [
    'inboxCounts',
    'inboxChannels',
    'visibleTabs',
    'answeredRecentlyCount',
    'hasConversations',
];

const withoutOpenConversation = <Key extends InboxReloadProp>(
    keys: Key[],
): Key[] => keys.filter((key) => !OPEN_CONVERSATION_KEYS.includes(key));

const cancelTokens: Record<string, { cancel: () => void }> = {};

/** Cancels the previous reload of the same kind, so an older response never lands after a newer one. */
const cancelsPreviousReload = (key: string) => ({
    onCancelToken: (token: { cancel: () => void }) => {
        cancelTokens[key]?.cancel();
        cancelTokens[key] = token;
    },
});

type InboxPage = Page<SharedData & InboxPageProps>;

const inboxPage = () => usePage<SharedData & InboxPageProps>();

/**
 * Changes the props of a reload before Inertia commits it. A list is placed
 * here and never with `router.replaceProp` in `onSuccess`: that is a second
 * commit, and a response landing between the two brings the old list back.
 */
const beforeInboxUpdate =
    (update: (page: InboxPage) => void) =>
    (page: Page): void =>
        update(page as InboxPage);

const conversationIdOf = (
    conversation: InboxPageProps['conversation'],
): string | null => transform(conversation, (open) => open.id, null);

const openConversationId = (): string | null =>
    conversationIdOf(inboxPage().props.conversation);

const openConversationQuery = (
    conversationId: string | null,
): Record<string, string> => {
    if (filled(conversationId)) {
        return { open_conversation: conversationId };
    }

    return {};
};

const listReloadOptions = () => ({
    only: INBOX_RELOAD_KEYS,
    reset: INBOX_SCROLL_KEYS,
});

const aroundOpenConversationReloadOptions = (conversationId: string) => ({
    only: withoutOpenConversation(INBOX_RELOAD_KEYS),
    reset: withoutOpenConversation(INBOX_SCROLL_KEYS),
    onSuccess: () => reloadOpenConversation(conversationId),
});

/**
 * A reload of every list from its first page, so a row the filters no longer
 * match leaves and new rows land in sort order. Only bulk resolves and an
 * explicit reorder start the lists over; the open post or conversation is left
 * out while one is open (the index route would pick its default one again) and
 * read again by name with `reloadOpenConversation`.
 */
export const inboxReloadOptions = () => {
    const conversationId = openConversationId();

    if (filled(conversationId)) {
        return aroundOpenConversationReloadOptions(conversationId);
    }

    return listReloadOptions();
};

export const reloadInboxCounts = (): void => {
    router.reload({
        only: INBOX_COUNT_KEYS,
        ...cancelsPreviousReload('counts'),
    });
};

const loadedListMessage = (
    page: InboxPage,
    messageId: string,
): InboxMessage | null =>
    toRaw(
        page.props.messages?.data.find((message) => message.id === messageId) ??
            null,
    );

/**
 * Reads the List view page holding `messageId` again, in place: the cards merge
 * by id, so the one acted on updates wherever the user scrolled to and every
 * other loaded page stays. Under a status filter, a card that did not come back
 * no longer matches it and leaves the list.
 */
const reloadListMessage = (messageId: string): void => {
    const before = loadedListMessage(inboxPage(), messageId);

    router.reload({
        only: ['messages'],
        data: { list_around: messageId },
        preserveUrl: true,
        ...cancelsPreviousReload('messages'),
        onBeforeUpdate: beforeInboxUpdate((page) => {
            const { filters, messages } = page.props;

            if (
                filled(before) &&
                filled(messages) &&
                filters.status !== InboxStatusFilter.All &&
                loadedListMessage(page, messageId) === before
            ) {
                page.props.messages = {
                    ...messages,
                    data: messages.data.filter(
                        (message) => message.id !== messageId,
                    ),
                };
            }
        }),
    });
};

interface InboxWriteCallbacks {
    onStart?: () => void;
    onSuccess?: () => void;
    onError?: (errors: Record<string, string>) => void;
    onHttpException?: () => false;
    onFinish?: () => void;
}

const toastRefusedWrite = (): false => {
    toast.error(trans('inbox.errors.action_failed'));

    return false;
};

/** A write the server refuses (403, 404) toasts instead of opening Inertia's error page. */
const httpExceptionHandler = (
    callbacks: InboxWriteCallbacks,
): (() => false) => {
    if (filled(callbacks.onHttpException)) {
        return callbacks.onHttpException;
    }

    return toastRefusedWrite;
};

/**
 * The options of a reply, retry, resolve or message. It runs async, so the
 * next click (another post, the next comment, a filter) never cancels it half
 * way, and it reads only the counts: the post, conversation or List page acted
 * on is read again in place afterwards, so no list starts over from page 1. A
 * response for a page the user already left is not applied there, so the counts
 * are read again for the page they are on.
 */
const writeOptions = (
    messageId: string | null,
    callbacks: InboxWriteCallbacks,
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
        onHttpException: httpExceptionHandler(callbacks),
        onFinish: callbacks.onFinish,
        onSuccess: () => {
            callbacks.onSuccess?.();

            if (usePage().url !== startedOn) {
                reloadInboxCounts();
            }

            if (filled(conversationId)) {
                if (openConversationId() === conversationId) {
                    reloadOpenConversation(conversationId, messageId);
                }

                return;
            }

            if (filled(messageId) && filled(inboxPage().props.messages)) {
                reloadListMessage(messageId);
            }
        },
    };
};

/** The options of a write on one message: its card is read again in place. */
export const inboxMessageWriteOptions = (
    messageId: string,
    callbacks: InboxWriteCallbacks = {},
) => writeOptions(messageId, callbacks);

/** The options of a write on the open conversation or a channel, not on one message. */
export const inboxWriteOptions = (callbacks: InboxWriteCallbacks = {}) =>
    writeOptions(null, callbacks);

interface OpenConversationFollowUp {
    conversationId: string | null;
    aroundMessageId: string | null;
    onSameConversation: () => void;
}

let pendingFollowUps: OpenConversationFollowUp[] = [];

/**
 * A newer reload of the open conversation cancels the one in flight, so what
 * the cancelled one still had to do after landing (mark new comments, read a
 * card again in place) waits here and runs once the newer one lands.
 */
const takeFollowUps = (
    conversationId: string | null,
): OpenConversationFollowUp[] => {
    const taken = pendingFollowUps.filter(
        (followUp) => followUp.conversationId === conversationId,
    );
    pendingFollowUps = [];

    return taken;
};

const replaceConversationMessages = (conversationId: string): void => {
    router.reload({
        only: ['conversationMessages', 'directMessages'],
        reset: ['conversationMessages', 'directMessages'],
        data: { open_conversation: conversationId },
        preserveUrl: true,
        ...cancelsPreviousReload('conversation-replace'),
    });
};

const reloadAroundMessage = (
    conversationId: string | null,
    aroundMessageId: string,
): void => {
    router.reload({
        only: ['conversationMessages'],
        data: {
            ...openConversationQuery(conversationId),
            conversation_around: aroundMessageId,
        },
        preserveUrl: true,
        ...cancelsPreviousReload(`conversation-around-${aroundMessageId}`),
    });
};

const aroundMessageIdsOf = (
    followUps: OpenConversationFollowUp[],
): string[] => [
    ...new Set(
        followUps.flatMap((followUp) => {
            if (filled(followUp.aroundMessageId)) {
                return [followUp.aroundMessageId];
            }

            return [];
        }),
    ),
];

const runFollowUps = (
    conversationId: string | null,
    followUps: OpenConversationFollowUp[],
): void => {
    followUps.forEach((followUp) => followUp.onSameConversation());

    if (blank(inboxPage().props.conversationMessages)) {
        return;
    }

    aroundMessageIdsOf(followUps).forEach((aroundMessageId) =>
        reloadAroundMessage(conversationId, aroundMessageId),
    );
};

/**
 * Reads the open post or conversation again, named by `open_conversation` so
 * the index route keeps it instead of picking its default one: its first page
 * (new comments land on top), then, for an action on a comment, the page
 * holding `aroundMessageId` so its card updates in place wherever the user
 * scrolled to (the comments merge by id). Direct messages merge their newest
 * page by id, so older pages the user loaded stay. If the conversation is gone
 * and another comes back, its comments replace the old ones. A post nobody had
 * commented on has no conversation yet, so the page's own ?post= reads it.
 */
export const reloadOpenConversation = (
    conversationId: string | null,
    aroundMessageId: string | null = null,
    onSameConversation: () => void = () => {},
): void => {
    pendingFollowUps.push({
        conversationId,
        aroundMessageId,
        onSameConversation,
    });

    router.reload({
        only: OPEN_CONVERSATION_KEYS,
        data: openConversationQuery(conversationId),
        preserveUrl: true,
        ...cancelsPreviousReload('conversation'),
        onSuccess: () => {
            const followUps = takeFollowUps(conversationId);
            const returned = conversationIdOf(inboxPage().props.conversation);

            if (filled(returned) && returned !== conversationId) {
                replaceConversationMessages(returned);

                return;
            }

            runFollowUps(conversationId, followUps);
        },
    });
};

export const reloadInbox = (): void => {
    router.reload(inboxReloadOptions());
};

const hasMorePages = (prop: InboxPageProp): boolean =>
    filled(usePage().scrollProps?.[prop]?.nextPage);

const isNewer = (
    row: InboxListedConversation,
    before: InboxListedConversation | null,
): boolean => {
    if (!filled(before)) {
        return true;
    }

    if (!filled(row.last_message_at)) {
        return false;
    }

    if (!filled(before.last_message_at)) {
        return true;
    }

    return dayjs(row.last_message_at).isAfter(before.last_message_at);
};

/** A row the sort shows newest first goes to the top once it has news. */
const goesToTop = (
    row: InboxListedConversation,
    before: InboxListedConversation | null,
    sort: InboxSort,
): boolean => {
    if (!isNewer(row, before)) {
        return false;
    }

    if (sort === InboxSort.Newest) {
        return true;
    }

    if (sort === InboxSort.UnansweredFirst) {
        return row.open_count > 0;
    }

    return false;
};

const withoutRow = (
    rows: InboxListedConversation[],
    row: InboxListedConversation,
): InboxListedConversation[] =>
    rows.filter((candidate) => !isSamePostCard(candidate, row));

/**
 * Puts the row of a conversation that changed where the list shows it: in its
 * place, or at the top when the sort shows it newest first. A conversation
 * not loaded yet joins at the top, or at the end of an oldest-first list once
 * every page is loaded. Under a status filter, a row the filters no longer
 * keep leaves the list.
 */
const placeConversationRow = (
    rows: InboxListedConversation[],
    before: InboxListedConversation | null,
    row: InboxListedConversation | null,
    filters: Pick<InboxFilters, 'sort' | 'status'>,
    hasMore: boolean,
): InboxListedConversation[] => {
    if (!filled(row)) {
        if (filled(before) && filters.status !== InboxStatusFilter.All) {
            return withoutRow(rows, before);
        }

        return rows;
    }

    if (goesToTop(row, before, filters.sort)) {
        return [row, ...withoutRow(rows, row)];
    }

    if (filled(before)) {
        return rows.map((candidate) => {
            if (isSamePostCard(candidate, row)) {
                return row;
            }

            return candidate;
        });
    }

    if (!hasMore) {
        return [...rows, row];
    }

    return rows;
};

const conversationRow = (
    conversationId: string,
    postId: string | null,
): InboxListedConversation | null => {
    const rows = inboxPage().props.conversations?.data ?? [];

    return toRaw(
        rows.find((row) =>
            isSamePostCard(row, { id: conversationId, post_id: postId }),
        ) ?? null,
    );
};

const filtersOf = (page: Page): string => JSON.stringify(page.props.filters);

/**
 * A live reload is read with the filters of the moment it starts. When a filter
 * visit lands while it is in flight, the list it would place into is another
 * one, so its result is dropped; the filter visit already read that list.
 */
const placedUnlessFiltersChanged = (
    place: (page: InboxPage) => void,
): ((page: Page) => void) => {
    const startedWith = filtersOf(usePage());

    return beforeInboxUpdate((page) => {
        if (filtersOf(page) !== startedWith) {
            return;
        }

        place(page);
    });
};

/**
 * Reads the row of a conversation that changed and puts it in the list
 * without starting the list over (By post and Messages).
 */
export const reloadConversationRow = (
    conversationId: string,
    postId: string | null,
): void => {
    router.reload({
        only: ['liveConversation'],
        data: { live_conversation: conversationId },
        preserveUrl: true,
        ...cancelsPreviousReload(`row-${conversationId}`),
        onBeforeUpdate: placedUnlessFiltersChanged((page) => {
            const { conversations, filters, liveConversation } = page.props;

            if (!filled(conversations)) {
                return;
            }

            page.props.conversations = {
                ...conversations,
                data: placeConversationRow(
                    conversations.data,
                    conversationRow(conversationId, postId),
                    liveConversation ?? null,
                    filters,
                    hasMorePages('conversations'),
                ),
            };
        }),
    });
};

const isCardOf = (message: InboxMessage, conversationId: string): boolean =>
    message.conversation?.id === conversationId;

/**
 * Puts the List view cards of a conversation that changed in the list: a
 * loaded card in its place, a new one at the top (at the end of an
 * oldest-first list once every page is loaded). Under a status filter, a card
 * the filters no longer keep leaves the list.
 */
const placeListCards = (
    messages: InboxMessage[],
    conversationId: string,
    cards: InboxMessage[],
    filters: Pick<InboxFilters, 'sort' | 'status'>,
    hasMore: boolean,
): InboxMessage[] => {
    const returned = new Map(cards.map((card) => [card.id, card]));
    const loaded = new Set(messages.map((message) => message.id));
    const fresh = cards.filter((card) => !loaded.has(card.id));

    const kept = messages.flatMap((message) => {
        const card = returned.get(message.id);

        if (filled(card)) {
            return [card];
        }

        if (
            isCardOf(message, conversationId) &&
            filters.status !== InboxStatusFilter.All
        ) {
            return [];
        }

        return [message];
    });

    if (blank(fresh)) {
        return kept;
    }

    if (filters.sort !== InboxSort.Oldest) {
        return [...fresh, ...kept];
    }

    if (!hasMore) {
        return [...kept, ...fresh];
    }

    return kept;
};

export const reloadListConversation = (conversationId: string): void => {
    router.reload({
        only: ['liveMessages'],
        data: { live_conversation: conversationId },
        preserveUrl: true,
        ...cancelsPreviousReload(`cards-${conversationId}`),
        onBeforeUpdate: placedUnlessFiltersChanged((page) => {
            const { filters, liveMessages, messages } = page.props;

            if (!filled(messages)) {
                return;
            }

            page.props.messages = {
                ...messages,
                data: placeListCards(
                    messages.data,
                    conversationId,
                    liveMessages ?? [],
                    filters,
                    hasMorePages('messages'),
                ),
            };
        }),
    });
};

export const applyInboxFilters = (
    view: InboxView,
    filters: InboxFilters,
    callbacks: Pick<InboxWriteCallbacks, 'onStart' | 'onFinish'>,
): void => {
    const visit = inboxFilterVisit(view, filters);

    router.get(visit.url, visit.query, {
        preserveState: true,
        preserveScroll: true,
        only: INBOX_PAGE_KEYS,
        reset: INBOX_NAVIGATION_SCROLL_KEYS,
        ...callbacks,
    });
};
