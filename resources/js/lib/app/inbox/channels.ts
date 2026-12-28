import { blank, filled } from '@/lib/helpers';
import {
    type InboxChannel,
    InboxConversationKind,
    type InboxSyncError,
    type InboxSyncState,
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

/** The @handle shown under a channel's name; pages and business profiles have none. */
export const inboxChannelHandle = (channel: InboxChannel): string | null => {
    if (NAMED_PLATFORMS.includes(channel.platform)) {
        return null;
    }

    return `@${channel.username}`;
};

export const channelShowsInTab = (
    channel: InboxChannel,
    tab: InboxTab,
): boolean => {
    if (tab === InboxTab.Mentions) {
        return filled(channel.mentions);
    }

    if (tab === InboxTab.Messages) {
        return filled(channel.direct_messages);
    }

    return true;
};

const KIND_TABS: Record<InboxConversationKind, InboxTab> = {
    [InboxConversationKind.Comment]: InboxTab.Comments,
    [InboxConversationKind.Review]: InboxTab.Comments,
    [InboxConversationKind.Mention]: InboxTab.Mentions,
    [InboxConversationKind.DirectMessage]: InboxTab.Messages,
};

const isSyncErrorOfTab = (state: InboxSyncState, tab: InboxTab): boolean => {
    if (blank(state.sync_error)) {
        return false;
    }

    return KIND_TABS[state.kind] === tab;
};

export const syncErrorInTab = (
    channel: InboxChannel,
    tab: InboxTab,
): InboxSyncError | null => {
    if (!channelShowsInTab(channel, tab)) {
        return null;
    }

    const states = channel.sync_states;

    if (!filled(states)) {
        return null;
    }

    const state = states.find((candidate): candidate is InboxSyncError =>
        isSyncErrorOfTab(candidate, tab),
    );

    if (!filled(state)) {
        return null;
    }

    return state;
};
