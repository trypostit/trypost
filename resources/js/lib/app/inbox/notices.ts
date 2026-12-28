import {
    type InboxChannel,
    InboxConversationKind,
    InboxReconnectReason,
    type InboxSyncError,
    InboxSyncErrorCategory,
    type InboxTab,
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
