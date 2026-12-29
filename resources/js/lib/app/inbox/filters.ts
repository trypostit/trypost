import { blank, filled } from '@/lib/helpers';
import { inbox as channelInboxIndex } from '@/routes/app/channels';
import { list as channelInboxList } from '@/routes/app/channels/inbox';
import { show as channelInboxConversation } from '@/routes/app/channels/inbox/conversations';
import { index as inboxIndex } from '@/routes/app/inbox';
import { show as showConversation } from '@/routes/app/inbox/conversations';
import { index as inboxListIndex } from '@/routes/app/inbox/list';
import {
    InboxConversationKind,
    InboxDateRange,
    InboxPostsFilter,
    InboxSort,
    InboxStatusFilter,
    InboxTab,
    InboxView,
    type InboxDirectConversation,
    type InboxFilters,
    type InboxListedConversation,
    type InboxPostConversation,
    type InboxUncommentedPost,
} from '@/types/app/inbox';

type PostCardIdentity = Pick<InboxListedConversation, 'id' | 'post_id'>;

const DEFAULT_INBOX_FILTERS: InboxFilters = {
    channels: [],
    status: InboxStatusFilter.All,
    sort: InboxSort.UnansweredFirst,
    range: InboxDateRange.Last7Days,
    tab: InboxTab.Comments,
    posts: InboxPostsFilter.Commented,
};

const QUERY_FILTER_KEYS = [
    'status',
    'sort',
    'range',
    'tab',
    'posts',
] as const satisfies readonly (keyof InboxFilters)[];

const FILTER_MENU_KEYS = [
    'status',
    'sort',
    'range',
] as const satisfies readonly (keyof InboxFilters)[];

/** Reset clears what the filter menu holds; the tab, the channel page and "Show all posts" are not part of it. */
export const resetInboxFilters = (filters: InboxFilters): InboxFilters => ({
    ...DEFAULT_INBOX_FILTERS,
    tab: filters.tab,
    channel: filters.channel,
    posts: filters.posts,
});

const inboxQuery = (
    filters: InboxFilters,
): Record<string, string | string[]> => {
    const query: Record<string, string | string[]> = {};

    if (filled(filters.channels)) {
        query.channels = filters.channels;
    }

    QUERY_FILTER_KEYS.forEach((key) => {
        const value = filters[key];

        if (filled(value) && value !== DEFAULT_INBOX_FILTERS[key]) {
            query[key] = value;
        }
    });

    return query;
};

export const isInboxFiltered = (filters: InboxFilters): boolean => {
    if (filled(filters.channels)) {
        return true;
    }

    return FILTER_MENU_KEYS.some(
        (key) => filters[key] !== DEFAULT_INBOX_FILTERS[key],
    );
};

let lastPosts: InboxPostsFilter = DEFAULT_INBOX_FILTERS.posts;

/**
 * Whether By post last showed every post, kept for the session, so coming
 * back from List, Mentions or Messages shows them again.
 */
export const rememberPosts = (posts: InboxPostsFilter): void => {
    lastPosts = posts;
};

export const rememberedPosts = (): InboxPostsFilter => lastPosts;

/** Mentions have no By post view, so they always open the list. */
const showsPostView = (view: InboxView, filters: InboxFilters): boolean => {
    if (view !== InboxView.Post) {
        return false;
    }

    return filters.tab !== InboxTab.Mentions;
};

const showsAllPosts = (view: InboxView, filters: InboxFilters): boolean => {
    if (view !== InboxView.Post) {
        return false;
    }

    return filters.tab === InboxTab.Comments;
};

const postsForView = (
    view: InboxView,
    filters: InboxFilters,
): InboxPostsFilter => {
    if (!showsAllPosts(view, filters)) {
        return InboxPostsFilter.Commented;
    }

    if (filters.posts === InboxPostsFilter.All) {
        return InboxPostsFilter.All;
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
    if (filled(filters.channel)) {
        return channelInboxIndex.url(filters.channel, { query });
    }

    return inboxIndex.url({ query });
};

const listViewUrl = (
    filters: InboxFilters,
    query: Record<string, string | string[]> = {},
): string => {
    if (filled(filters.channel)) {
        return channelInboxList.url(filters.channel, { query });
    }

    return inboxListIndex.url({ query });
};

const viewUrl = (
    view: InboxView,
    filters: InboxFilters,
    query: Record<string, string | string[]> = {},
): string => {
    if (showsPostView(view, filters)) {
        return postViewUrl(filters, query);
    }

    return listViewUrl(filters, query);
};

export const inboxViewUrl = (view: InboxView, filters: InboxFilters): string =>
    viewUrl(view, filters, inboxQuery(filtersForView(view, filters)));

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
    postViewUrl(filters, { ...inboxQuery(filters), post: postId });

/** The same post card or conversation, even when one side has no conversation yet. */
export const isSamePostCard = (
    item: PostCardIdentity,
    other: PostCardIdentity | null,
): boolean => {
    if (!filled(other)) {
        return false;
    }

    if (filled(item.id) && filled(other.id)) {
        return item.id === other.id;
    }

    if (blank(item.post_id)) {
        return false;
    }

    return item.post_id === other.post_id;
};

export const postCardKey = (item: PostCardIdentity): string => {
    if (filled(item.id)) {
        return item.id;
    }

    return `post-${item.post_id}`;
};

const appliedFilters = (
    view: InboxView,
    filters: InboxFilters,
): InboxFilters => {
    if (showsAllPosts(view, filters)) {
        return filters;
    }

    return { ...filters, posts: InboxPostsFilter.Commented };
};

export const inboxFilterVisit = (
    view: InboxView,
    filters: InboxFilters,
): { url: string; query: Record<string, string | string[]> } => ({
    url: viewUrl(view, filters),
    query: inboxQuery(appliedFilters(view, filters)),
});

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

export const isUncommentedPost = (
    item: InboxListedConversation,
): item is InboxUncommentedPost => {
    return blank(item.id);
};

export const channelIdsInScope = (filters: InboxFilters): string[] => {
    if (filled(filters.channel)) {
        return [filters.channel];
    }

    return filters.channels;
};
