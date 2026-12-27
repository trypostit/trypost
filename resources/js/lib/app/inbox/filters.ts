import { blank, filled } from '@/lib/helpers';
import { inbox as channelInboxIndex } from '@/routes/app/channels';
import { list as channelInboxList } from '@/routes/app/channels/inbox';
import { show as channelInboxConversation } from '@/routes/app/channels/inbox/conversations';
import { index as inboxIndex } from '@/routes/app/inbox';
import { show as showConversation } from '@/routes/app/inbox/conversations';
import { index as inboxListIndex } from '@/routes/app/inbox/list';
import type {
    InboxDirectConversation,
    InboxFilters,
    InboxListedConversation,
    InboxPostConversation,
    InboxPostsFilter,
    InboxView,
} from '@/types/app/inbox';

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

const postsForView = (
    view: InboxView,
    filters: InboxFilters,
): InboxPostsFilter => {
    if (!showsAllPosts(view, filters)) {
        return 'commented';
    }

    if (filters.posts === 'all') {
        return 'all';
    }

    return lastPosts;
};

/** "Show all posts" only applies to By post, which brings back the last choice. */
const filtersForView = (
    view: InboxView,
    filters: InboxFilters,
): InboxFilters => ({
    ...filters,
    posts: postsForView(view, filters),
});

const postViewUrl = (
    filters: InboxFilters,
    query: Record<string, string | string[]> = {},
): string => {
    if (filters.channel) {
        return channelInboxIndex.url(filters.channel, { query });
    }

    return inboxIndex.url({ query });
};

const listViewUrl = (
    filters: InboxFilters,
    query: Record<string, string | string[]> = {},
): string => {
    if (filters.channel) {
        return channelInboxList.url(filters.channel, { query });
    }

    return inboxListIndex.url({ query });
};

export const inboxViewUrl = (
    view: InboxView,
    filters: InboxFilters,
): string => {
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
        return channelInboxConversation.url(
            { account: filters.channel, conversation: conversationId },
            { query },
        );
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

export const inboxItemKey = (item: {
    id: string | null;
    post_id: string | null;
}): string => item.id ?? `post-${item.post_id}`;

const appliedFilters = (
    view: InboxView,
    filters: InboxFilters,
): InboxFilters => {
    if (showsAllPosts(view, filters)) {
        return filters;
    }

    return { ...filters, posts: 'commented' };
};

export const filterVisitUrl = (
    view: InboxView,
    filters: InboxFilters,
): string => {
    if (showsPostView(view, filters)) {
        return postViewUrl(filters);
    }

    return listViewUrl(filters);
};

export const filterVisitQuery = (
    view: InboxView,
    filters: InboxFilters,
): Record<string, string | string[]> =>
    inboxQuery(appliedFilters(view, filters));

export const isDirectConversation = (
    item: InboxListedConversation,
): item is InboxDirectConversation => {
    return item.kind === 'direct_message';
};

export const isPostConversation = (
    item: InboxListedConversation,
): item is InboxPostConversation => {
    return item.kind !== 'direct_message';
};
