import { filled } from '@/lib/helpers';
import type {
    InboxChannel,
    InboxConversationKind,
    InboxSyncError,
    InboxTab,
} from '@/types/app/inbox';
import { Platform } from '@/types/platform';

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

export const channelShowsInTab = (
    channel: InboxChannel,
    tab: InboxTab,
): boolean => {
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

export const syncErrorInTab = (
    channel: InboxChannel,
    tab: InboxTab,
): InboxSyncError | null => {
    if (!channelShowsInTab(channel, tab)) {
        return null;
    }

    return (
        (channel.sync_states ?? []).find(
            (state): state is InboxSyncError =>
                state.sync_error !== null && KIND_TABS[state.kind] === tab,
        ) ?? null
    );
};
