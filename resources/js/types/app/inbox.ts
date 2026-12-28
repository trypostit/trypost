import type { MediaType } from '@/lib/mediaType';
import type { PlatformValue } from '@/types/platform';
import type { SocialAccountStatusValue } from '@/types/social-account-status';

export const INBOX_ORIGINS = ['trypost', 'network'] as const;

export type InboxOrigin = (typeof INBOX_ORIGINS)[number];

export const INBOX_VIEWS = ['post', 'list', 'messages'] as const;

export type InboxView = (typeof INBOX_VIEWS)[number];

export const INBOX_TABS = ['comments', 'mentions', 'messages'] as const;

export type InboxTab = (typeof INBOX_TABS)[number];

/** Why a channel must be reconnected: its comments, mentions or messages tab lost access, or it never let TryPost read messages. */
export type InboxReconnectReason =
    'comments' | 'mentions' | 'messages' | 'message_access';

export type InboxFeedMode = 'comments' | 'mentions' | 'reviews';

export const INBOX_CONVERSATION_KINDS = [
    'comment',
    'review',
    'mention',
    'direct_message',
] as const;

export type InboxConversationKind = (typeof INBOX_CONVERSATION_KINDS)[number];

export const InboxMessageDirection = {
    Inbound: 'inbound',
    Outbound: 'outbound',
} as const;

export type InboxMessageDirection =
    (typeof InboxMessageDirection)[keyof typeof InboxMessageDirection];

export const INBOX_REVIEW_REPLY_STATES = [
    'pending',
    'approved',
    'rejected',
] as const;

export type InboxReviewReplyState = (typeof INBOX_REVIEW_REPLY_STATES)[number];

export const INBOX_REPLY_LENGTH_UNITS = ['characters', 'bytes'] as const;

export type InboxTextLengthUnit = (typeof INBOX_REPLY_LENGTH_UNITS)[number];

export const INBOX_DELIVERY_STATUSES = ['sending', 'sent', 'failed'] as const;

export type InboxDeliveryStatus = (typeof INBOX_DELIVERY_STATUSES)[number];

export const INBOX_DELIVERY_ERRORS = [
    'delivery_failed',
    'delivery_window_closed',
    'delivery_messages_unavailable',
    'delivery_unconfirmed',
    'delivery_reply_not_allowed',
    'delivery_insufficient_balance',
    'delivery_inbox_off',
] as const;

export type InboxDeliveryError = (typeof INBOX_DELIVERY_ERRORS)[number];

export const INBOX_STATUS_FILTERS = [
    'all',
    'unanswered',
    'answered',
    'resolved',
] as const;

export type InboxStatusFilter = (typeof INBOX_STATUS_FILTERS)[number];

export const INBOX_SORTS = ['unanswered_first', 'newest', 'oldest'] as const;

export type InboxSort = (typeof INBOX_SORTS)[number];

export const INBOX_POSTS_FILTERS = ['commented', 'all'] as const;

export type InboxPostsFilter = (typeof INBOX_POSTS_FILTERS)[number];

export const INBOX_DATE_RANGES = ['7d', '30d', '6m', '12m'] as const;

export type InboxDateRange = (typeof INBOX_DATE_RANGES)[number];

export const INBOX_RESOLVE_SCOPES = [
    'message',
    'thread',
    'conversation',
    'all',
    'older',
] as const;

export type InboxResolveScope = (typeof INBOX_RESOLVE_SCOPES)[number];

export interface InboxMediaItem {
    type: MediaType;
    url: string;
    thumbnail_url?: string | null;
}

export const InboxDirectMessageContentType = {
    SharedPost: 'shared_post',
    StoryReply: 'story_reply',
    StoryMention: 'story_mention',
    Attachment: 'attachment',
    Unsupported: 'unsupported',
} as const;

export type InboxDirectMessageContentType =
    (typeof InboxDirectMessageContentType)[keyof typeof InboxDirectMessageContentType];

export const INBOX_STORY_CONTENT_TYPES: InboxDirectMessageContentType[] = [
    InboxDirectMessageContentType.StoryReply,
    InboxDirectMessageContentType.StoryMention,
];

interface InboxContentThumbnail {
    thumbnail_url?: string;
    thumbnail_type?: MediaType;
}

export interface InboxSharedPostContent extends InboxContentThumbnail {
    type: typeof InboxDirectMessageContentType.SharedPost;
    url: string;
    title?: string;
}

export interface InboxStoryContent extends InboxContentThumbnail {
    type:
        | typeof InboxDirectMessageContentType.StoryReply
        | typeof InboxDirectMessageContentType.StoryMention;
    url?: string;
}

export interface InboxAttachmentContent {
    type: typeof InboxDirectMessageContentType.Attachment;
    url?: string;
    title?: string;
}

export interface InboxUnsupportedContent {
    type: typeof InboxDirectMessageContentType.Unsupported;
}

export type InboxDirectMessageContent =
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
    origin: InboxOrigin | null;
    author: {
        name: string | null;
        username: string | null;
        avatar_url: string | null;
    };
    body: string | null;
    media: InboxMediaItem[] | null;
    platform_url: string | null;
    platform_created_at: string | null;
    can_retry: boolean;
    accepts_replies: boolean;
    can_delete: boolean;
    resolved_at: string | null;
    removed_at: string | null;
    hidden_at: string | null;
    has_pending_media: boolean;
    is_open: boolean;
    is_subject?: boolean;
    thread?: InboxMessage[];
    conversation?: InboxConversation;
}

export interface InboxInboundMessage extends InboxMessageBase {
    direction: typeof InboxMessageDirection.Inbound;
    delivery_status: null;
    delivery_error: null;
    delivery_error_code: null;
    sent_by: null;
}

export interface InboxOutboundMessage extends InboxMessageBase {
    direction: typeof InboxMessageDirection.Outbound;
    delivery_status: InboxDeliveryStatus | null;
    delivery_error: string | null;
    delivery_error_code: InboxDeliveryError | null;
    sent_by: { id: string; name: string } | null;
}

export type InboxMessage = InboxInboundMessage | InboxOutboundMessage;

interface InboxDirectMessageFields {
    content: InboxDirectMessageContent | null;
    reactions: string[];
}

/** A message of a direct conversation, with what only direct messages carry. */
export type InboxDirectMessage = InboxMessage & InboxDirectMessageFields;

interface InboxReviewReplyFields {
    review_reply_state: InboxReviewReplyState | null;
    policy_violation: string | null;
    rejection_reason: string | null;
}

/** A message of a review: the review itself, or the channel's reply waiting on Google's approval. */
export type InboxReviewMessage = InboxMessage & InboxReviewReplyFields;

export interface InboxLinkedPost {
    id: string;
    origin: InboxOrigin | null;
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
    last_message?: InboxDirectMessage | null;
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
    is_connected: boolean;
    open_count: number;
    kinds: InboxConversationKind[];
    replies: InboxChannelReplies;
    mentions: InboxChannelMentions | null;
    direct_messages: InboxChannelDirectMessages | null;
    sync_states?: InboxSyncState[];
}

export interface InboxChannelReplies {
    max_length: number;
    unit: InboxTextLengthUnit;
    prefills_mention: boolean;
}

/** Present only on a channel whose network has mentions in the inbox. */
export interface InboxChannelMentions {
    has_access: boolean;
}

/** Present only on a channel whose network has direct messages in the inbox. */
export interface InboxChannelDirectMessages {
    has_access: boolean;
    max_length: number;
    unit: InboxTextLengthUnit;
}

export const INBOX_SYNC_ERROR_CATEGORIES = [
    'messages_unavailable',
    'permission_missing',
    'failing',
] as const;

export type InboxSyncErrorCategory =
    (typeof INBOX_SYNC_ERROR_CATEGORIES)[number];

export interface InboxSyncState {
    kind: InboxConversationKind;
    sync_error: InboxSyncErrorCategory | null;
    last_synced_at: string | null;
}

export interface InboxSyncError extends InboxSyncState {
    sync_error: InboxSyncErrorCategory;
}

/** What a channel's notice above the inbox asks: to reconnect it, or to look at why its sync stopped. */
export type InboxChannelNotice =
    | {
          type: 'reconnect';
          channel: InboxChannel;
          reason: InboxReconnectReason;
      }
    | { type: 'sync_error'; channel: InboxChannel; error: InboxSyncError };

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

/** A tab the inbox shows, with its open count; a tab the channels in view cannot have is left out. */
export interface InboxVisibleTab {
    tab: InboxTab;
    count: number;
}

export const INBOX_SCORE_LEVELS = [
    'getting_started',
    'finding_your_voice',
    'replying_regularly',
    'conversing_consistently',
    'community_champion',
] as const;

export type InboxScoreLevel = (typeof INBOX_SCORE_LEVELS)[number];

interface InboxScoreBasis {
    comments_count: number;
    answered_count: number;
    range: InboxDateRange;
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
    directMessages: InboxScrollProp<InboxDirectMessage> | null;
    isConversationOpened: boolean;
    messages: InboxScrollProp<InboxMessage> | null;
    answeredRecentlyCount: number | null;
    visibleTabs: InboxVisibleTab[];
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
