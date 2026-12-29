import { clamp, filled } from '@/lib/helpers';
import { isImage, isVideo, type MediaType } from '@/lib/mediaType';
import type {
    InboxLinkedPost,
    InboxMediaItem,
    InboxPostConversation,
} from '@/types/app/inbox';

export const isImageOrVideo = (item: {
    type: MediaType | null;
    mime_type?: string | null;
}): boolean => {
    if (isImage(item)) {
        return true;
    }

    return isVideo(item);
};

export const postVisuals = (
    conversation: InboxPostConversation,
): InboxLinkedPost['media'] =>
    (conversation.post?.media ?? []).filter(isImageOrVideo);

/** The post's own media, as the open post shows it; the stored subject for a post not linked yet. */
export const conversationVisuals = (
    conversation: InboxPostConversation,
): Array<InboxLinkedPost['media'][number] | InboxMediaItem> => {
    const visuals = postVisuals(conversation);

    if (filled(visuals)) {
        return visuals;
    }

    return conversation.subject.media ?? [];
};

export const extraVisualCount = (visuals: unknown[]): number =>
    clamp(visuals.length - 1, 0, Infinity);
