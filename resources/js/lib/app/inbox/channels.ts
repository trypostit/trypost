import { blank, filled } from '@/lib/helpers';
import { channelName } from '@/types/app/channel';
import {
    type InboxChannel,
    InboxConversationKind,
    type InboxConversationChannel,
    type InboxSyncError,
    type InboxSyncState,
    InboxTab,
} from '@/types/app/inbox';
import { Platform, type PlatformValue } from '@/types/platform';

type ChannelIdentity = Pick<
    InboxConversationChannel,
    'platform' | 'username' | 'display_name'
>;

/** Pages and business profiles have a name, not a handle, so they show no @. */
const NAMED_PLATFORMS: PlatformValue[] = [
    Platform.Facebook,
    Platform.GoogleBusiness,
];

export const inboxChannelHandle = (channel: ChannelIdentity): string | null => {
    if (NAMED_PLATFORMS.includes(channel.platform)) {
        return null;
    }

    return `@${channel.username}`;
};

/** How a sentence names a channel: its @handle, or the name of a page or business profile. */
export const inboxChannelLabel = (channel: ChannelIdentity): string => {
    const handle = inboxChannelHandle(channel);

    if (filled(handle)) {
        return handle;
    }

    return channelName(channel);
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
