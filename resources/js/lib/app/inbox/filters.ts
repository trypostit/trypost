import { blank, filled } from '@/lib/helpers';
import { inbox as channelInboxIndex } from '@/routes/app/channels';
import { show as channelInboxConversation } from '@/routes/app/channels/inbox/conversations';
import { index as inboxIndex } from '@/routes/app/inbox';
import { show as showConversation } from '@/routes/app/inbox/conversations';
import {
    InboxConversationKind,
    InboxDateRange,
    type InboxDirectConversation,
    type InboxFilters,
    type InboxListedConversation,
    type InboxPostConversation,
    InboxPostsFilter,
    InboxSort,
    InboxStatusFilter,
    InboxTab,
    InboxView,
} from '@/types/app/inbox';

export const DEFAULT_INBOX_FILTERS: InboxFilters = {
    channels: [],
    status: InboxStatusFilter.All,
    sort: InboxSort.UnansweredFirst,
    range: InboxDateRange.Last7Days,
    tab: InboxTab.Comments,
    posts: InboxPostsFilter.Commented,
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

let lastPosts: InboxPostsFilter = DEFAULT_INBOX_FILTERS.posts;

/**
 * Whether By post last showed every post, kept for the session, so coming
 * back from Mentions, Messages or a review channel shows them again.
 */
export const rememberPosts = (posts: InboxPostsFilter): void => {
    lastPosts = posts;
};

export const rememberedPosts = (): InboxPostsFilter => lastPosts;

const showsAllPosts = (view: InboxView, filters: InboxFilters): boolean => {
    if (view !== InboxView.Post) {
        return false;
    }

    return filters.tab === InboxTab.Comments;
};

export const inboxPageUrl = (
    filters: InboxFilters,
    query: Record<string, string | string[]> = {},
): string => {
    if (filled(filters.channel)) {
        return channelInboxIndex.url(filters.channel, { query });
    }

    return inboxIndex.url({ query });
};

export const conversationUrl = (
    conversationId: string,
    filters: InboxFilters,
): string => {
    const query = inboxQuery(filters);

    if (filled(filters.channel)) {
        return channelInboxConversation.url(
            { account: filters.channel, conversation: conversationId },
            { query },
        );
    }

    return showConversation.url(conversationId, { query });
};

/** A post nobody commented on yet has no conversation, so By post opens it by its post. */
export const inboxPostUrl = (postId: string, filters: InboxFilters): string =>
    inboxPageUrl(filters, { ...inboxQuery(filters), post: postId });

/** The same post card or conversation, even when one side has no conversation yet. */
export const isSamePostCard = (
    item: { id: string | null; post_id: string | null },
    other: { id: string | null; post_id: string | null } | null,
): boolean => {
    if (!filled(other)) {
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

export const postCardKey = (item: {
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

    return { ...filters, posts: InboxPostsFilter.Commented };
};

export const filterVisitQuery = (
    view: InboxView,
    filters: InboxFilters,
): Record<string, string | string[]> =>
    inboxQuery(appliedFilters(view, filters));

export const isDirectConversation = (
    item: InboxListedConversation,
): item is InboxDirectConversation => {
    return item.kind === InboxConversationKind.DirectMessage;
};

export const isPostConversation = (
    item: InboxListedConversation,
): item is InboxPostConversation => {
    return item.kind !== InboxConversationKind.DirectMessage;
};
