import { router, usePage } from '@inertiajs/vue3';
import { toRaw } from 'vue';

import { blank, clamp, filled } from '@/lib/helpers';
import { isImage, isVideo } from '@/lib/mediaType';
import { inbox as channelInboxIndex } from '@/routes/app/channels';
import { list as channelInboxList } from '@/routes/app/channels/inbox';
import { show as channelInboxConversation } from '@/routes/app/channels/inbox/conversations';
import { index as inboxIndex } from '@/routes/app/inbox';
import { show as showConversation } from '@/routes/app/inbox/conversations';
import { index as inboxListIndex } from '@/routes/app/inbox/list';
import type {
    InboxChannel,
    InboxConversationKind,
    InboxDateRange,
    InboxDirectContent,
    InboxFilters,
    InboxLinkedPost,
    InboxMediaItem,
    InboxMessage,
    InboxPostConversation,
    InboxPostsFilter,
    InboxScrollProp,
    InboxSyncError,
    InboxTab,
    InboxView,
} from '@/types/app/inbox';
import { Platform, type PlatformValue } from '@/types/platform';

export const INBOX_RELOAD_KEYS = [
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

export const INBOX_SCROLL_KEYS = ['conversations', 'messages', 'directMessages'];

/** Leaving the open post (another post, tab or filters) also starts its comments over. */
export const INBOX_NAVIGATION_SCROLL_KEYS = [...INBOX_SCROLL_KEYS, 'conversationMessages'];

/**
 * Every prop of the inbox page. Inertia sends `reset` keys as partial data, so a
 * filter visit that resets the scroll lists must ask for the whole page too, or
 * the filters, view and counts keep their old values.
 */
const INBOX_PAGE_KEYS = [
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

const OPEN_CONVERSATION_KEYS = ['conversation', 'conversationMessages', 'directMessages'];

export const INBOX_COUNT_KEYS = [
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
const withoutOpenConversation = (keys: string[]): string[] =>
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
const latestOnly = (key: string) => ({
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

export const DEFAULT_INBOX_FILTERS: InboxFilters = {
    channels: [],
    status: 'all',
    sort: 'unanswered_first',
    range: '12m',
    tab: 'comments',
    posts: 'commented',
};

export const inboxQuery = (
    filters: InboxFilters,
): Record<string, string | string[]> => {
    const query: Record<string, string | string[]> = {};

    if (filled(filters.channels)) {
        query.channels = filters.channels;
    }

    (['status', 'sort', 'range', 'tab', 'posts'] as const).forEach((key) => {
        const value = filters[key];

        if (value && value !== DEFAULT_INBOX_FILTERS[key]) {
            query[key] = value;
        }
    });

    return query;
};

export const isInboxFiltered = (filters: InboxFilters): boolean => {
    if (filled(filters.channels)) {
        return true;
    }

    return (['status', 'sort', 'range'] as const).some(
        (key) => filters[key] !== DEFAULT_INBOX_FILTERS[key],
    );
};

const COMMENTS_VIEWS: InboxView[] = ['post', 'list'];

let lastCommentsView: InboxView = 'post';

/**
 * The view (By post or List) the user last had on Comments, kept for the
 * session so coming back from Mentions or Messages opens it again.
 */
export const rememberCommentsView = (view: InboxView): void => {
    if (COMMENTS_VIEWS.includes(view)) {
        lastCommentsView = view;
    }
};

export const commentsView = (): InboxView => lastCommentsView;

let lastPosts: InboxPostsFilter = DEFAULT_INBOX_FILTERS.posts;

/**
 * Whether By post last showed every post, kept for the session like the
 * view, so coming back from List, Mentions or Messages shows them again.
 */
export const rememberPosts = (posts: InboxPostsFilter): void => {
    lastPosts = posts;
};

export const rememberedPosts = (): InboxPostsFilter => lastPosts;

/** Mentions have no By post view, so they always open the list. */
const showsPostView = (view: InboxView, filters: InboxFilters): boolean => {
    if (view !== 'post') {
        return false;
    }

    return filters.tab !== 'mentions';
};

const showsAllPosts = (view: InboxView, filters: InboxFilters): boolean => {
    if (view !== 'post') {
        return false;
    }

    return filters.tab === 'comments';
};

const postsForView = (view: InboxView, filters: InboxFilters): InboxPostsFilter => {
    if (!showsAllPosts(view, filters)) {
        return 'commented';
    }

    if (filters.posts === 'all') {
        return 'all';
    }

    return lastPosts;
};

/** "Show all posts" only applies to By post, which brings back the last choice. */
const filtersForView = (view: InboxView, filters: InboxFilters): InboxFilters => ({
    ...filters,
    posts: postsForView(view, filters),
});

const postViewUrl = (filters: InboxFilters, query: Record<string, string | string[]> = {}): string => {
    if (filters.channel) {
        return channelInboxIndex.url(filters.channel, { query });
    }

    return inboxIndex.url({ query });
};

const listViewUrl = (filters: InboxFilters, query: Record<string, string | string[]> = {}): string => {
    if (filters.channel) {
        return channelInboxList.url(filters.channel, { query });
    }

    return inboxListIndex.url({ query });
};

export const inboxViewUrl = (view: InboxView, filters: InboxFilters): string => {
    const query = inboxQuery(filtersForView(view, filters));

    if (showsPostView(view, filters)) {
        return postViewUrl(filters, query);
    }

    return listViewUrl(filters, query);
};

export const conversationUrl = (
    conversationId: string,
    filters: InboxFilters,
): string => {
    const query = inboxQuery(filters);

    if (filters.channel) {
        return channelInboxConversation.url({ account: filters.channel, conversation: conversationId }, { query });
    }

    return showConversation.url(conversationId, { query });
};

/** A post nobody commented on yet has no conversation, so By post opens it by its post. */
export const inboxPostUrl = (postId: string, filters: InboxFilters): string =>
    postViewUrl(filters, { ...inboxQuery(filters), post: postId });

/** The same post card or conversation, even when one side has no conversation yet. */
export const isSameInboxItem = (
    item: { id: string | null; post_id: string | null },
    other: { id: string | null; post_id: string | null } | null,
): boolean => {
    if (!other) {
        return false;
    }

    if (item.id && other.id) {
        return item.id === other.id;
    }

    if (blank(item.post_id)) {
        return false;
    }

    return item.post_id === other.post_id;
};

export const inboxItemKey = (item: { id: string | null; post_id: string | null }): string =>
    item.id ?? `post-${item.post_id}`;

const appliedFilters = (view: InboxView, filters: InboxFilters): InboxFilters => {
    if (showsAllPosts(view, filters)) {
        return filters;
    }

    return { ...filters, posts: 'commented' };
};

const viewBaseUrl = (view: InboxView, filters: InboxFilters): string => {
    if (showsPostView(view, filters)) {
        return postViewUrl(filters);
    }

    return listViewUrl(filters);
};

export const applyInboxFilters = (
    view: InboxView,
    filters: InboxFilters,
): void => {
    router.get(
        viewBaseUrl(view, filters),
        inboxQuery(appliedFilters(view, filters)),
        {
            preserveState: true,
            preserveScroll: true,
            only: INBOX_PAGE_KEYS,
            reset: INBOX_NAVIGATION_SCROLL_KEYS,
        },
    );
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

export interface InboxThread {
    root: InboxMessage;
    messages: InboxMessage[];
}

export const byCreatedAt = (a: { platform_created_at: string | null }, b: { platform_created_at: string | null }): number =>
    (a.platform_created_at ?? '').localeCompare(b.platform_created_at ?? '');

const replyRootId = (reply: InboxMessage, rootIds: Set<string>): string => {
    if (reply.root_id && rootIds.has(reply.root_id)) {
        return reply.root_id;
    }

    return reply.parent_id ?? '';
};

/** Top-level comments newest first, each with its replies oldest first, as a thread reads. */
export const buildThreads = (messages: InboxMessage[]): InboxThread[] => {
    const ids = new Set(messages.map((message) => message.id));
    const roots = messages.filter(
        (message) => !message.parent_id || !ids.has(message.parent_id),
    );
    const rootIds = new Set(roots.map((root) => root.id));
    const repliesByRoot = new Map<string, InboxMessage[]>();

    messages
        .filter((message) => !rootIds.has(message.id))
        .forEach((reply) => {
            const rootId = replyRootId(reply, rootIds);
            repliesByRoot.set(rootId, [
                ...(repliesByRoot.get(rootId) ?? []),
                reply,
            ]);
        });

    return [...roots].sort((a, b) => byCreatedAt(b, a)).map((root) => ({
        root,
        messages: [root, ...(repliesByRoot.get(root.id) ?? []).sort(byCreatedAt)],
    }));
};

export const threadOf = (message: InboxMessage): InboxThread =>
    buildThreads([message, ...(message.thread ?? [])]).find(
        (thread) => thread.root.id === message.id,
    ) ?? { root: message, messages: [message] };

export const isInbound = (message: InboxMessage): boolean =>
    message.direction === 'inbound';

export const DATE_RANGE_KEYS: Record<InboxDateRange, string> = {
    '7d': 'last_7_days',
    '30d': 'last_30_days',
    '6m': 'last_6_months',
    '12m': 'last_12_months',
};

/**
 * How a message Meta cannot show is named: Messenger says it expired,
 * Instagram that it is unavailable, as each app does.
 */
export const unavailableMessageKeys = (platform: PlatformValue | null): { title: string; body: string } => {
    if (platform === Platform.Facebook) {
        return { title: 'inbox.direct.content.expired_title', body: 'inbox.direct.content.expired_body' };
    }

    return { title: 'inbox.direct.content.unavailable_title', body: 'inbox.direct.content.unavailable_body' };
};

export const hasSharedPreview = (content: InboxDirectContent): boolean => {
    if (content.type !== 'shared_post') {
        return false;
    }

    if (filled(content.thumbnail_url)) {
        return true;
    }

    return filled(content.title);
};

const REEL_URL = /\/reels?\//;

export const isSharedReel = (content: InboxDirectContent): boolean => {
    if (content.type !== 'shared_post') {
        return false;
    }

    if (isVideo({ type: content.thumbnail_type })) {
        return true;
    }

    return REEL_URL.test(content.url ?? '');
};

/**
 * A DM that shows nothing Meta delivered: unsupported content, a share
 * with neither a preview nor a link, or no text, media or content at all.
 * Media still being copied to our storage is on its way, not missing.
 */
export const isUnavailableMessage = (message: InboxMessage): boolean => {
    if (message.removed_at || message.has_pending_media) {
        return false;
    }

    const content = message.content;

    if (!content) {
        return blank(message.body) && blank(message.media);
    }

    if (content.type === 'unsupported') {
        return true;
    }

    if (content.type !== 'shared_post') {
        return false;
    }

    return !hasSharedPreview(content) && blank(content.url);
};

export const isOnlyLink = (body: string | null | undefined): boolean => /^https?:\/\/\S+$/i.test((body ?? '').trim());

const STORY_CONTENT_TYPES = ['story_reply', 'story_mention'];

const sharedPostPreviewKey = (content: InboxDirectContent): string => {
    if (isSharedReel(content)) {
        return 'inbox.direct.content.shared_reel';
    }

    return 'inbox.direct.content.shared_post';
};

export const directMessagePreviewKey = (message: InboxMessage, platform: PlatformValue | null): string => {
    const content = message.content;

    if (message.removed_at) {
        return 'inbox.direct.removed';
    }

    if (isUnavailableMessage(message)) {
        return unavailableMessageKeys(platform).title;
    }

    if (content?.type === 'shared_post') {
        return sharedPostPreviewKey(content);
    }

    if (content && STORY_CONTENT_TYPES.includes(content.type)) {
        return `inbox.direct.content.${content.type}`;
    }

    if (isOnlyLink(message.body)) {
        return 'inbox.direct.shared_link';
    }

    return 'inbox.direct.attachment';
};

/** Pages and business profiles have a name, not a handle, so they show no @. */
const NAMED_PLATFORMS: string[] = [Platform.Facebook, Platform.GoogleBusiness];

export const inboxChannelName = (channel: InboxChannel): string => {
    if (!NAMED_PLATFORMS.includes(channel.platform)) {
        return `@${channel.username}`;
    }

    if (filled(channel.display_name)) {
        return channel.display_name;
    }

    return channel.username;
};

export const channelShowsInTab = (channel: InboxChannel, tab: InboxTab): boolean => {
    if (tab === 'mentions') {
        return channel.supports_mentions;
    }

    if (tab === 'messages') {
        return channel.supports_direct_messages;
    }

    return true;
};

const KIND_TABS: Record<InboxConversationKind, InboxTab> = {
    comment: 'comments',
    review: 'comments',
    mention: 'mentions',
    direct_message: 'messages',
};

export const syncErrorInTab = (channel: InboxChannel, tab: InboxTab): InboxSyncError | null => {
    if (!channelShowsInTab(channel, tab)) {
        return null;
    }

    return (
        (channel.sync_states ?? []).find(
            (state): state is InboxSyncError => state.sync_error !== null && KIND_TABS[state.kind] === tab,
        ) ?? null
    );
};

export const isVisual = (item: { type: string | null; mime_type?: string | null }): boolean => {
    if (isImage(item)) {
        return true;
    }

    return isVideo(item);
};

export const postVisuals = (conversation: InboxPostConversation): InboxLinkedPost['media'] =>
    (conversation.post?.media ?? []).filter(isVisual);

/** The post's own media, as the open post shows it; the stored subject for a post not linked yet. */
export const conversationVisuals = (conversation: InboxPostConversation): Array<InboxLinkedPost['media'][number] | InboxMediaItem> => {
    const visuals = postVisuals(conversation);

    if (filled(visuals)) {
        return visuals;
    }

    return conversation.subject.media ?? [];
};

export const answeredCount = (conversation: { inbound_count: number; open_count: number }): number =>
    conversation.inbound_count - Math.min(conversation.open_count, conversation.inbound_count);

export const answeredShare = (answered: number, total: number): number => {
    if (total <= 0) {
        return 100;
    }

    return Math.round((clamp(answered, 0, total) / total) * 100);
};
