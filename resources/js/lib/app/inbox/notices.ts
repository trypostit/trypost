import {
    channelShowsInTab,
    syncErrorInTab,
    tabAccess,
} from '@/lib/app/inbox/channels';
import { filled } from '@/lib/helpers';
import {
    type InboxChannel,
    type InboxChannelNotice,
    InboxChannelNoticeType,
    InboxConversationKind,
    InboxReconnectReason,
    type InboxSyncError,
    InboxSyncErrorCategory,
    InboxTab,
    InboxView,
} from '@/types/app/inbox';
import { Platform } from '@/types/platform';

/** Reviews read as their own word on a channel that has no comments. */
const syncErrorNoun = (error: InboxSyncError, tab: InboxTab): string => {
    if (error.kind === InboxConversationKind.Review) {
        return 'reviews';
    }

    return tab;
};

export const syncErrorTitleKey = (
    error: InboxSyncError,
    tab: InboxTab,
): string => {
    if (error.sync_error === InboxSyncErrorCategory.MessagesUnavailable) {
        return 'inbox.sync_error.messages_unavailable_title';
    }

    return `inbox.sync_error.title_${syncErrorNoun(error, tab)}`;
};

const messageAccessLineKey = (channel: InboxChannel): string => {
    if (channel.platform === Platform.Bluesky) {
        return 'inbox.notices.reconnect_one.bluesky_message_access';
    }

    return 'inbox.notices.reconnect_one.message_access';
};

/** The one-line ask to reconnect a single channel, naming what it brings back to the tab. */
export const reconnectLineKey = (
    channel: InboxChannel,
    reason: InboxReconnectReason,
): string => {
    if (reason === InboxReconnectReason.MessageAccess) {
        return messageAccessLineKey(channel);
    }

    if (
        reason === InboxReconnectReason.Comments &&
        channel.platform === Platform.GoogleBusiness
    ) {
        return 'inbox.notices.reconnect_one.reviews';
    }

    return `inbox.notices.reconnect_one.${reason}`;
};

interface NoticeScope {
    channels: InboxChannel[];
    tab: InboxTab;
    view: InboxView;
}

type IsSyncErrorDismissed = (
    channel: InboxChannel,
    error: InboxSyncError,
) => boolean;

const canSync = (channel: InboxChannel): boolean => {
    if (!channel.has_inbox_comment_access) {
        return false;
    }

    return channel.is_connected;
};

const channelsWithoutInboxAccess = (scope: NoticeScope): InboxChannel[] =>
    scope.channels.filter((channel) => {
        if (canSync(channel)) {
            return false;
        }

        return channelShowsInTab(channel, scope.tab);
    });

const channelsMissingTabAccess = (
    channels: InboxChannel[],
    tab: InboxTab,
): InboxChannel[] =>
    channels.filter((channel) => {
        const access = tabAccess(channel, tab);

        if (!filled(access)) {
            return false;
        }

        if (!canSync(channel)) {
            return false;
        }

        return !access.has_access;
    });

const channelsWithoutMentionAccess = (scope: NoticeScope): InboxChannel[] => {
    if (scope.tab !== InboxTab.Mentions) {
        return [];
    }

    return channelsMissingTabAccess(scope.channels, InboxTab.Mentions);
};

const channelsWithoutMessageAccess = (scope: NoticeScope): InboxChannel[] => {
    if (scope.view !== InboxView.Messages) {
        return [];
    }

    return channelsMissingTabAccess(scope.channels, InboxTab.Messages);
};

const channelsWithSyncError = (
    scope: NoticeScope,
    isDismissed: IsSyncErrorDismissed,
): { channel: InboxChannel; error: InboxSyncError }[] =>
    scope.channels.flatMap((channel) => {
        if (!canSync(channel)) {
            return [];
        }

        const error = syncErrorInTab(channel, scope.tab);

        if (!filled(error)) {
            return [];
        }

        if (isDismissed(channel, error)) {
            return [];
        }

        return [{ channel, error }];
    });

const reconnectNotices = (scope: NoticeScope): InboxChannelNotice[] => [
    ...channelsWithoutInboxAccess(scope).map((channel) => ({
        type: InboxChannelNoticeType.Reconnect,
        channel,
        reason: scope.tab,
    })),
    ...channelsWithoutMentionAccess(scope).map((channel) => ({
        type: InboxChannelNoticeType.Reconnect,
        channel,
        reason: InboxReconnectReason.Mentions,
    })),
    ...channelsWithoutMessageAccess(scope).map((channel) => ({
        type: InboxChannelNoticeType.Reconnect,
        channel,
        reason: InboxReconnectReason.MessageAccess,
    })),
];

/** One notice per channel: reconnecting also fixes its sync, so a channel asked to reconnect shows no sync error next to it. */
export const inboxChannelNotices = (
    scope: NoticeScope,
    isDismissed: IsSyncErrorDismissed,
): InboxChannelNotice[] => {
    const reconnects = reconnectNotices(scope);
    const reconnectingIds = reconnects.map((notice) => notice.channel.id);

    const syncErrorNotices = channelsWithSyncError(scope, isDismissed)
        .filter(({ channel }) => !reconnectingIds.includes(channel.id))
        .map(({ channel, error }) => ({
            type: InboxChannelNoticeType.SyncError,
            channel,
            error,
        }));

    return [...reconnects, ...syncErrorNotices];
};
