import { getPlatformLabel } from '@/composables/usePlatformLogo';
import { clamp, filled } from '@/lib/helpers';
import {
    InboxMessageDirection,
    type InboxMessage,
    type InboxReviewMessage,
} from '@/types/app/inbox';
import type { PlatformValue } from '@/types/platform';

export interface InboxCommentThread {
    root: InboxMessage;
    messages: InboxMessage[];
}

export const byCreatedAt = (
    a: { platform_created_at: string | null },
    b: { platform_created_at: string | null },
): number =>
    (a.platform_created_at ?? '').localeCompare(b.platform_created_at ?? '');

const replyRootId = (reply: InboxMessage, rootIds: Set<string>): string => {
    if (reply.root_id && rootIds.has(reply.root_id)) {
        return reply.root_id;
    }

    return reply.parent_id ?? '';
};

const isThreadRoot = (message: InboxMessage, ids: Set<string>): boolean => {
    if (!filled(message.parent_id)) {
        return true;
    }

    return !ids.has(message.parent_id);
};

/** Top-level comments newest first, each with its replies oldest first, as a thread reads. */
export const buildThreads = (
    messages: InboxMessage[],
): InboxCommentThread[] => {
    const ids = new Set(messages.map((message) => message.id));
    const roots = messages.filter((message) => isThreadRoot(message, ids));
    const rootIds = new Set(roots.map((root) => root.id));
    const repliesByRoot = new Map<string, InboxMessage[]>();

    messages
        .filter((message) => !rootIds.has(message.id))
        .forEach((reply) => {
            const rootId = replyRootId(reply, rootIds);
            repliesByRoot.set(rootId, [
                ...(repliesByRoot.get(rootId) ?? []),
                reply,
            ]);
        });

    return [...roots]
        .sort((a, b) => byCreatedAt(b, a))
        .map((root) => ({
            root,
            messages: [
                root,
                ...(repliesByRoot.get(root.id) ?? []).sort(byCreatedAt),
            ],
        }));
};

export const threadFromTree = (message: InboxMessage): InboxCommentThread =>
    buildThreads([message, ...(message.thread ?? [])]).find(
        (thread) => thread.root.id === message.id,
    ) ?? { root: message, messages: [message] };

export const isInbound = (message: Pick<InboxMessage, 'direction'>): boolean =>
    message.direction === InboxMessageDirection.Inbound;

export const isOutbound = (message: Pick<InboxMessage, 'direction'>): boolean =>
    message.direction === InboxMessageDirection.Outbound;

export const isReviewMessage = (
    message: InboxMessage,
): message is InboxReviewMessage => {
    return 'review_reply_state' in message;
};

const countedAnswered = (conversation: {
    inbound_count: number;
    open_count: number;
}): number =>
    conversation.inbound_count -
    Math.min(conversation.open_count, conversation.inbound_count);

/** The server's answered count when it sent one, never above the comments received. */
export const answeredCount = (conversation: {
    inbound_count: number;
    open_count: number;
    answered_count?: number;
}): number => {
    if (!filled(conversation.answered_count)) {
        return countedAnswered(conversation);
    }

    return Math.min(conversation.answered_count, conversation.inbound_count);
};

export const answeredPercentage = (answered: number, total: number): number => {
    if (total <= 0) {
        return 100;
    }

    return Math.round((clamp(answered, 0, total) / total) * 100);
};

export const inboxAuthorName = (
    message: InboxMessage,
    platform: PlatformValue,
): string => {
    if (filled(message.author.name)) {
        return message.author.name;
    }

    if (filled(message.author.username)) {
        return message.author.username;
    }

    return getPlatformLabel(platform);
};
