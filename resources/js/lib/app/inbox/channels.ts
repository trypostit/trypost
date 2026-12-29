import { blank, filled } from '@/lib/helpers';
import { channelName } from '@/types/app/channel';
import {
    type InboxChannel,
    type InboxConversationChannel,
    InboxConversationKind,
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

const COMMENTS_ACCESS = { has_access: true };

/** A channel's access to a tab, null when its network has no such tab. */
export const tabAccess = (
    channel: InboxChannel,
    tab: InboxTab,
): { has_access: boolean } | null => {
    if (tab === InboxTab.Mentions) {
        return channel.mentions;
    }

    if (tab === InboxTab.Messages) {
        return channel.direct_messages;
    }

    return COMMENTS_ACCESS;
};

export const hasTabAccess = (channel: InboxChannel, tab: InboxTab): boolean => {
    const access = tabAccess(channel, tab);

    if (!filled(access)) {
        return false;
    }

    return access.has_access;
};

export const channelShowsInTab = (
    channel: InboxChannel,
    tab: InboxTab,
): boolean => filled(tabAccess(channel, tab));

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

const selectedChannels = (
    channels: InboxChannel[],
    channelIds: string[],
): InboxChannel[] =>
    channels.filter((channel) => channelIds.includes(channel.id));

const channelsInScope = (
    channels: InboxChannel[],
    channelIds: string[],
): InboxChannel[] => {
    if (blank(channelIds)) {
        return channels;
    }

    return selectedChannels(channels, channelIds);
};

const hasOnlyReviews = (channel: InboxChannel): boolean => {
    if (!channel.kinds.includes(InboxConversationKind.Review)) {
        return false;
    }

    return !channel.kinds.includes(InboxConversationKind.Comment);
};

export const isReviewOnly = (
    channels: InboxChannel[],
    channelIds: string[],
): boolean => {
    const scope = channelsInScope(channels, channelIds);

    if (blank(scope)) {
        return false;
    }

    return scope.every(hasOnlyReviews);
};

export const scopePlatform = (
    channels: InboxChannel[],
    channelIds: string[],
): PlatformValue | null => {
    const platforms = new Set(
        selectedChannels(channels, channelIds).map(
            (channel) => channel.platform,
        ),
    );

    if (platforms.size !== 1) {
        return null;
    }

    return [...platforms][0];
};
