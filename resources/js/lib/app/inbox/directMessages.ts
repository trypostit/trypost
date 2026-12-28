import { blank, filled } from '@/lib/helpers';
import { isVideo } from '@/lib/mediaType';
import {
    INBOX_STORY_CONTENT_TYPES,
    InboxDirectMessageContentType,
    type InboxDirectMessageContent,
    type InboxDirectMessage,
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

export const hasSharedPostPreview = (
    content: InboxDirectMessageContent,
): boolean => {
    if (content.type !== InboxDirectMessageContentType.SharedPost) {
        return false;
    }

    if (filled(content.thumbnail_url)) {
        return true;
    }

    return filled(content.title);
};

const REEL_URL = /\/reels?\//;

export const isSharedReel = (content: InboxDirectMessageContent): boolean => {
    if (content.type !== InboxDirectMessageContentType.SharedPost) {
        return false;
    }

    if (isVideo({ type: content.thumbnail_type })) {
        return true;
    }

    return REEL_URL.test(content.url ?? '');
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

export const isOnlyLink = (body: string | null | undefined): boolean =>
    /^https?:\/\/\S+$/i.test((body ?? '').trim());

export const isStoryContent = (
    content: InboxDirectMessageContent | null | undefined,
): content is InboxStoryContent => {
    if (!content) {
        return false;
    }

    return INBOX_STORY_CONTENT_TYPES.includes(content.type);
};

const sharedPostPreviewKey = (content: InboxDirectMessageContent): string => {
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

    if (message.removed_at) {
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
