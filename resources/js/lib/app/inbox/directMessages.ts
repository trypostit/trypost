import { getPlatformLabel } from '@/composables/usePlatformLogo';
import date from '@/date';
import dayjs from '@/dayjs';
import { textParts } from '@/lib/app/inbox/links';
import { byCreatedAt } from '@/lib/app/inbox/threads';
import { blank, filled } from '@/lib/helpers';
import { isVideo, MediaType } from '@/lib/mediaType';
import {
    INBOX_STORY_CONTENT_TYPES,
    InboxDirectMessageContentType,
    type InboxAttachmentContent,
    type InboxDirectConversation,
    type InboxDirectMessage,
    type InboxDirectMessageContent,
    type InboxDirectMessageDay,
    type InboxMediaItem,
    type InboxSharedPostContent,
    type InboxStoryContent,
} from '@/types/app/inbox';
import { Platform, type PlatformValue } from '@/types/platform';

/**
 * How a message Meta cannot show is named: Messenger says it expired,
 * Instagram that it is unavailable, as each app does.
 */
export const unavailableMessageKeys = (
    platform: PlatformValue | null,
): { title: string; body: string } => {
    if (platform === Platform.Facebook) {
        return {
            title: 'inbox.direct_messages.content.expired_title',
            body: 'inbox.direct_messages.content.expired_body',
        };
    }

    return {
        title: 'inbox.direct_messages.content.unavailable_title',
        body: 'inbox.direct_messages.content.unavailable_body',
    };
};

const hasSharedPostPreview = (content: InboxDirectMessageContent): boolean => {
    if (content.type !== InboxDirectMessageContentType.SharedPost) {
        return false;
    }

    if (filled(content.thumbnail_url)) {
        return true;
    }

    return filled(content.title);
};

const REEL_PATH_SEGMENTS = ['reel', 'reels'];

const isReelUrl = (url: string): boolean => {
    try {
        return new URL(url).pathname
            .split('/')
            .some((segment) => REEL_PATH_SEGMENTS.includes(segment));
    } catch {
        return false;
    }
};

export const isSharedReel = (content: InboxDirectMessageContent): boolean => {
    if (content.type !== InboxDirectMessageContentType.SharedPost) {
        return false;
    }

    if (isVideo({ type: content.thumbnail_type })) {
        return true;
    }

    return isReelUrl(content.url);
};

const isEmptyMessage = (message: InboxDirectMessage): boolean => {
    if (filled(message.body)) {
        return false;
    }

    return blank(message.media);
};

/**
 * A direct message that shows nothing Meta delivered: unsupported content, a share
 * with neither a preview nor a link, or no text, media or content at all.
 * Media still being copied to our storage is on its way, not missing.
 */
export const isUnavailableMessage = (message: InboxDirectMessage): boolean => {
    if (filled(message.removed_at)) {
        return false;
    }

    if (message.has_pending_media) {
        return false;
    }

    const content = message.content;

    if (!filled(content)) {
        return isEmptyMessage(message);
    }

    if (content.type === InboxDirectMessageContentType.Unsupported) {
        return true;
    }

    if (content.type !== InboxDirectMessageContentType.SharedPost) {
        return false;
    }

    if (hasSharedPostPreview(content)) {
        return false;
    }

    return blank(content.url);
};

export const isOnlyLink = (body: string | null): boolean => {
    if (!filled(body)) {
        return false;
    }

    const parts = textParts(body.trim());

    if (parts.length !== 1) {
        return false;
    }

    return filled(parts[0].href);
};

const isStoryContent = (
    content: InboxDirectMessageContent | null,
): content is InboxStoryContent => {
    if (!filled(content)) {
        return false;
    }

    return INBOX_STORY_CONTENT_TYPES.includes(content.type);
};

export const sharedPostPreviewKey = (
    content: InboxDirectMessageContent,
): string => {
    if (isSharedReel(content)) {
        return 'inbox.direct_messages.content.shared_reel';
    }

    return 'inbox.direct_messages.content.shared_post';
};

export const directMessagePreviewKey = (
    message: InboxDirectMessage,
    platform: PlatformValue | null,
): string => {
    const content = message.content;

    if (filled(message.removed_at)) {
        return 'inbox.direct_messages.removed';
    }

    if (isUnavailableMessage(message)) {
        return unavailableMessageKeys(platform).title;
    }

    if (content?.type === InboxDirectMessageContentType.SharedPost) {
        return sharedPostPreviewKey(content);
    }

    if (isStoryContent(content)) {
        return `inbox.direct_messages.content.${content.type}`;
    }

    if (isOnlyLink(message.body)) {
        return 'inbox.direct_messages.shared_link';
    }

    return 'inbox.direct_messages.attachment';
};

const RUN_GAP_MINUTES = 5;

const senderId = (message: InboxDirectMessage): string | null => {
    if (filled(message.sent_by)) {
        return message.sent_by.id;
    }

    return null;
};

const continuesRun = (
    previous: InboxDirectMessage | undefined,
    message: InboxDirectMessage | undefined,
): boolean => {
    if (!filled(previous)) {
        return false;
    }

    if (!filled(message)) {
        return false;
    }

    if (previous.direction !== message.direction) {
        return false;
    }

    if (senderId(previous) !== senderId(message)) {
        return false;
    }

    if (
        blank(previous.platform_created_at) ||
        blank(message.platform_created_at)
    ) {
        return false;
    }

    return (
        dayjs(message.platform_created_at).diff(
            dayjs(previous.platform_created_at),
            'minute',
        ) < RUN_GAP_MINUTES
    );
};

export const startsRun = (
    messages: InboxDirectMessage[],
    index: number,
): boolean => {
    return !continuesRun(messages[index - 1], messages[index]);
};

export const endsRun = (
    messages: InboxDirectMessage[],
    index: number,
): boolean => {
    return !continuesRun(messages[index], messages[index + 1]);
};

export const participantName = (
    conversation: InboxDirectConversation,
): string => {
    const participant = conversation.participant;

    if (filled(participant.name)) {
        return participant.name;
    }

    if (filled(participant.username)) {
        return participant.username;
    }

    return getPlatformLabel(conversation.channel.platform);
};

export const participantHandle = (
    conversation: InboxDirectConversation,
): string => {
    if (filled(conversation.participant.username)) {
        return `@${conversation.participant.username}`;
    }

    return participantName(conversation);
};

export const sharedPostContent = (
    content: InboxDirectMessageContent | null,
): InboxSharedPostContent | null => {
    if (!filled(content)) {
        return null;
    }

    if (content.type !== InboxDirectMessageContentType.SharedPost) {
        return null;
    }

    if (hasSharedPostPreview(content)) {
        return content;
    }

    if (filled(content.url)) {
        return content;
    }

    return null;
};

export const storyContent = (
    content: InboxDirectMessageContent | null,
): InboxStoryContent | null => {
    if (isStoryContent(content)) {
        return content;
    }

    return null;
};

export const attachmentContent = (
    content: InboxDirectMessageContent | null,
): InboxAttachmentContent | null => {
    if (!filled(content)) {
        return null;
    }

    if (content.type === InboxDirectMessageContentType.Attachment) {
        return content;
    }

    return null;
};

const sharedPostVisualType = (post: InboxSharedPostContent): MediaType => {
    if (isVideo({ type: post.thumbnail_type })) {
        return MediaType.Video;
    }

    return MediaType.Image;
};

export const sharedPostVisual = (
    post: InboxSharedPostContent | null,
): InboxMediaItem | null => {
    if (!filled(post)) {
        return null;
    }

    if (!filled(post.thumbnail_url)) {
        return null;
    }

    return {
        type: sharedPostVisualType(post),
        url: post.thumbnail_url,
        thumbnail_url: null,
    };
};

const messageDay = (message: InboxDirectMessage): string => {
    if (filled(message.platform_created_at)) {
        return date.formatDate(message.platform_created_at);
    }

    return '';
};

export const directMessagesByDay = (
    messages: InboxDirectMessage[],
): InboxDirectMessageDay[] => {
    const groups: InboxDirectMessageDay[] = [];

    for (const message of messages) {
        const day = messageDay(message);
        const last = groups.at(-1);

        if (last?.day === day) {
            last.messages.push(message);

            continue;
        }

        groups.push({ day, messages: [message] });
    }

    return groups;
};

const byCreatedAtThenId = (
    a: InboxDirectMessage,
    b: InboxDirectMessage,
): number => {
    const byTime = byCreatedAt(a, b);

    if (byTime !== 0) {
        return byTime;
    }

    return a.id.localeCompare(b.id);
};

/** The server pages newest first; the thread reads oldest first. */
export const directMessagesOldestFirst = (
    messages: InboxDirectMessage[],
): InboxDirectMessage[] => [...messages].sort(byCreatedAtThenId);
