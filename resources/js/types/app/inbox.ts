import type { MediaType } from '@/lib/mediaType';
import type { PlatformValue } from '@/types/platform';
import type { SocialAccountStatusValue } from '@/types/social-account-status';

export type InboxView = 'post' | 'list' | 'messages';

export type InboxTab = 'comments' | 'mentions' | 'messages';

/** Why a channel must be reconnected: its comments, mentions or messages tab lost access, or it never let TryPost read messages. */
export type InboxReconnectReason =
    'comments' | 'mentions' | 'messages' | 'message_access';

export type InboxFeedMode = 'comments' | 'mentions' | 'reviews';

export type InboxConversationKind =
    'comment' | 'review' | 'mention' | 'direct_message';

export const InboxMessageDirection = {
    Inbound: 'inbound',
    Outbound: 'outbound',
} as const;

export type InboxMessageDirection =
    (typeof InboxMessageDirection)[keyof typeof InboxMessageDirection];

export type InboxReviewReplyState = 'pending' | 'approved' | 'rejected';

export type InboxReplyLengthUnit = 'characters' | 'bytes';

export type InboxDeliveryStatus = 'sending' | 'sent' | 'failed';

export type InboxStatusFilter = 'all' | 'unanswered' | 'answered' | 'resolved';

export type InboxSort = 'unanswered_first' | 'newest' | 'oldest';
export type InboxPostsFilter = 'commented' | 'all';

export type InboxDateRange = '7d' | '30d' | '6m' | '12m';

export type InboxResolveScope =
    'message' | 'thread' | 'conversation' | 'all' | 'older';

export interface InboxMediaItem {
    type: MediaType;
    url: string;
    thumbnail_url?: string | null;
}

export const InboxDirectContentType = {
    SharedPost: 'shared_post',
    StoryReply: 'story_reply',
    StoryMention: 'story_mention',
    Attachment: 'attachment',
    Unsupported: 'unsupported',
} as const;

export type InboxDirectContentType =
    (typeof InboxDirectContentType)[keyof typeof InboxDirectContentType];

export const INBOX_STORY_CONTENT_TYPES: InboxDirectContentType[] = [
    InboxDirectContentType.StoryReply,
    InboxDirectContentType.StoryMention,
];

interface InboxContentThumbnail {
    thumbnail_url?: string;
    thumbnail_type?: MediaType;
}

export interface InboxSharedPostContent extends InboxContentThumbnail {
    type: typeof InboxDirectContentType.SharedPost;
    url: string;
    title?: string;
}

export interface InboxStoryContent extends InboxContentThumbnail {
    type:
        | typeof InboxDirectContentType.StoryReply
        | typeof InboxDirectContentType.StoryMention;
    url?: string;
}

export interface InboxAttachmentContent {
    type: typeof InboxDirectContentType.Attachment;
    url?: string;
    title?: string;
}

export interface InboxUnsupportedContent {
    type: typeof InboxDirectContentType.Unsupported;
}

export type InboxDirectContent =
    | InboxSharedPostContent
    | InboxStoryContent
    | InboxAttachmentContent
    | InboxUnsupportedContent;

export interface InboxConversationChannel {
    id: string;
    platform: PlatformValue;
    username: string;
    display_name: string | null;
    avatar_url: string | null;
}

interface InboxMessageBase {
    id: string;
    parent_id: string | null;
    root_id: string | null;
    origin: 'trypost' | 'network' | null;
    author: {
        name: string | null;
        username: string | null;
        avatar_url: string | null;
    };
    body: string | null;
    media: InboxMediaItem[] | null;
    content?: InboxDirectContent | null;
    reactions?: string[];
    platform_url: string | null;
    platform_created_at: string | null;
    can_retry: boolean;
    accepts_replies: boolean;
    can_delete: boolean;
    review_reply_state: InboxReviewReplyState | null;
    rejection_reason: string | null;
    resolved_at: string | null;
    removed_at: string | null;
    hidden_at: string | null;
    has_pending_media?: boolean;
    is_open: boolean;
    is_subject?: boolean;
    thread?: InboxMessage[];
    conversation?: InboxConversation;
}

export interface InboxInboundMessage extends InboxMessageBase {
    direction: typeof InboxMessageDirection.Inbound;
    delivery_status: null;
    delivery_error: null;
    sent_by: null;
}

export interface InboxOutboundMessage extends InboxMessageBase {
    direction: typeof InboxMessageDirection.Outbound;
    delivery_status: InboxDeliveryStatus | null;
    delivery_error: string | null;
    sent_by: { id: string; name: string } | null;
}

export type InboxMessage = InboxInboundMessage | InboxOutboundMessage;

export interface InboxLinkedPost {
    id: string;
    origin: 'trypost' | 'network' | null;
    created_by: string | null;
    created_at: string | null;
    media: Array<{
        id: string | null;
        url: string;
        type: MediaType | null;
        mime_type: string | null;
        meta: { cover_offset_ms: number | null };
    }>;
}

interface InboxConversationSubject {
    text: string | null;
    media: InboxMediaItem[] | null;
    url: string | null;
    published_at: string | null;
}

interface InboxParticipant {
    name: string | null;
    username: string | null;
    avatar_url: string | null;
}

interface InboxConversationBase {
    id: string;
    channel: InboxConversationChannel;
    subject: InboxConversationSubject;
    post_id: string | null;
    open_count: number;
    answered_count?: number;
    inbound_count: number;
    last_message_at: string | null;
    last_inbound_at: string | null;
}

export interface InboxCommentConversation extends InboxConversationBase {
    kind: 'comment';
    post: InboxLinkedPost | null;
}

export interface InboxMentionConversation extends InboxConversationBase {
    kind: 'mention';
    participant: InboxParticipant;
    post: InboxLinkedPost | null;
}

export interface InboxReviewConversation extends InboxConversationBase {
    kind: 'review';
    participant: InboxParticipant;
    post: InboxLinkedPost | null;
    rating: number | null;
}

export interface InboxDirectConversation extends InboxConversationBase {
    kind: 'direct_message';
    participant: InboxParticipant;
    reply_window_ends_at: string | null;
    can_send_message: boolean;
    is_resolved?: boolean;
    last_message?: InboxMessage | null;
}

export type InboxThreadConversation =
    | InboxCommentConversation
    | InboxMentionConversation
    | InboxReviewConversation;

export type InboxConversation =
    InboxThreadConversation | InboxDirectConversation;

/** A post nobody has commented on yet, listed by "Show all posts" next to the conversations. */
export interface InboxUncommentedPost extends Omit<
    InboxCommentConversation,
    'id'
> {
    id: null;
}

export type InboxPostConversation =
    InboxThreadConversation | InboxUncommentedPost;

/** A card of the conversations list: a post's conversation on By post, a direct conversation on Messages. */
export type InboxListedConversation =
    InboxPostConversation | InboxDirectConversation;

export interface InboxChannel {
    id: string;
    platform: PlatformValue;
    username: string;
    display_name: string | null;
    avatar_url: string | null;
    has_inbox_comment_access: boolean;
    supports_mentions: boolean;
    has_mention_access: boolean;
    is_connected: boolean;
    open_count: number;
    max_reply_length: number;
    prefills_mention: boolean;
    kinds: InboxConversationKind[];
    reply_length_unit: InboxReplyLengthUnit;
    supports_direct_messages: boolean;
    has_direct_message_access: boolean;
    max_message_length: number;
    message_length_unit: InboxReplyLengthUnit | null;
    sync_states?: InboxSyncState[];
}

export type InboxSyncErrorCategory =
    'messages_unavailable' | 'permission_missing' | 'failing';

export interface InboxSyncState {
    kind: InboxConversationKind;
    sync_error: InboxSyncErrorCategory | null;
    last_synced_at: string | null;
}

export interface InboxSyncError extends InboxSyncState {
    sync_error: InboxSyncErrorCategory;
}

export interface InboxFilterChannel {
    id: string;
    platform: PlatformValue;
    username: string;
    display_name: string | null;
    avatar_url: string | null;
    status: SocialAccountStatusValue;
    has_inbox: boolean;
}

export interface InboxFilters {
    channels: string[];
    /** The channel whose own inbox page this is (channels/{id}/inbox); the URL holds it, not the channel filter. */
    channel?: string | null;
    status: InboxStatusFilter;
    sort: InboxSort;
    range: InboxDateRange;
    tab: InboxTab;
    posts: InboxPostsFilter;
}

export interface InboxTabCounts {
    comments: number;
    mentions: number | null;
    messages: number | null;
}

export type InboxScoreLevel =
    | 'getting_started'
    | 'finding_your_voice'
    | 'replying_regularly'
    | 'conversing_consistently'
    | 'community_champion';

interface InboxScoreBasis {
    comments_count: number;
    answered_count: number;
    window_days: number;
    starts_at: string;
    ends_at: string;
    timezone: string;
}

/** Too few comments in the window to score: every measure is missing together. */
export interface InboxUnscored extends InboxScoreBasis {
    score: null;
    level: null;
    response_rate: null;
    response_speed: null;
    consistency: null;
}

export interface InboxScored extends InboxScoreBasis {
    score: number;
    level: InboxScoreLevel;
    response_rate: number;
    response_speed: number;
    consistency: number;
}

export type InboxScore = InboxUnscored | InboxScored;

export interface InboxMentionNetwork {
    platform: PlatformValue;
}

export interface InboxCounts {
    total: number;
    channels: Record<string, number>;
}

export interface InboxScrollProp<T> {
    data: T[];
}

export interface InboxPageProps {
    view: InboxView;
    filters: InboxFilters;
    conversations: InboxScrollProp<InboxListedConversation> | null;
    conversation: InboxListedConversation | null;
    conversationMessages: InboxScrollProp<InboxMessage> | null;
    directMessages: InboxScrollProp<InboxMessage> | null;
    isConversationOpened: boolean;
    messages: InboxScrollProp<InboxMessage> | null;
    answeredRecentlyCount: number | null;
    tabCounts: InboxTabCounts;
    inboxScore?: InboxScore;
    mentionNetworks: InboxMentionNetwork[];
    inboxChannels: InboxChannel[];
    filterChannels: InboxFilterChannel[];
    hasInboxChannels: boolean;
    hasConversations: boolean;
    liveConversation?: InboxListedConversation | null;
    liveMessages?: InboxMessage[];
    backfillDays: number;
    canReply: boolean;
}

export type InboxPageProp = keyof InboxPageProps;
