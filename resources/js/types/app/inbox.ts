import type { MediaType } from '@/lib/mediaType';
import type { CannedResponse } from '@/types/app/canned-response';
import type { PlatformValue } from '@/types/platform';
import type { SocialAccountStatusValue } from '@/types/social-account-status';

export const InboxOrigin = {
    TryPost: 'trypost',
    Network: 'network',
} as const;

export type InboxOrigin = (typeof InboxOrigin)[keyof typeof InboxOrigin];

export const InboxView = {
    Post: 'post',
    List: 'list',
    Messages: 'messages',
} as const;

export type InboxView = (typeof InboxView)[keyof typeof InboxView];

export const InboxTab = {
    Comments: 'comments',
    Mentions: 'mentions',
    Messages: 'messages',
} as const;

export type InboxTab = (typeof InboxTab)[keyof typeof InboxTab];

/** Why a channel must be reconnected: its comments, mentions or messages tab lost access, or it never let TryPost read messages. */
export const InboxReconnectReason = {
    Comments: 'comments',
    Mentions: 'mentions',
    Messages: 'messages',
    MessageAccess: 'message_access',
} as const;

export type InboxReconnectReason =
    (typeof InboxReconnectReason)[keyof typeof InboxReconnectReason];

export const InboxFeedMode = {
    Comments: 'comments',
    Mentions: 'mentions',
    Reviews: 'reviews',
} as const;

export type InboxFeedMode = (typeof InboxFeedMode)[keyof typeof InboxFeedMode];

export const InboxConversationKind = {
    Comment: 'comment',
    Review: 'review',
    Mention: 'mention',
    DirectMessage: 'direct_message',
} as const;

export type InboxConversationKind =
    (typeof InboxConversationKind)[keyof typeof InboxConversationKind];

export const InboxMessageDirection = {
    Inbound: 'inbound',
    Outbound: 'outbound',
} as const;

export type InboxMessageDirection =
    (typeof InboxMessageDirection)[keyof typeof InboxMessageDirection];

export const InboxReviewReplyState = {
    Pending: 'pending',
    Approved: 'approved',
    Rejected: 'rejected',
} as const;

export type InboxReviewReplyState =
    (typeof InboxReviewReplyState)[keyof typeof InboxReviewReplyState];

export const InboxTextLengthUnit = {
    Characters: 'characters',
    Bytes: 'bytes',
} as const;

export type InboxTextLengthUnit =
    (typeof InboxTextLengthUnit)[keyof typeof InboxTextLengthUnit];

export const InboxDeliveryStatus = {
    Sending: 'sending',
    Sent: 'sent',
    Failed: 'failed',
} as const;

export type InboxDeliveryStatus =
    (typeof InboxDeliveryStatus)[keyof typeof InboxDeliveryStatus];

export const InboxDeliveryError = {
    Failed: 'delivery_failed',
    WindowClosed: 'delivery_window_closed',
    MessagesUnavailable: 'delivery_messages_unavailable',
    Unconfirmed: 'delivery_unconfirmed',
    ReplyNotAllowed: 'delivery_reply_not_allowed',
    InsufficientBalance: 'delivery_insufficient_balance',
    InboxOff: 'delivery_inbox_off',
} as const;

export type InboxDeliveryError =
    (typeof InboxDeliveryError)[keyof typeof InboxDeliveryError];

export const InboxStatusFilter = {
    All: 'all',
    Unanswered: 'unanswered',
    Answered: 'answered',
    Resolved: 'resolved',
} as const;

export type InboxStatusFilter =
    (typeof InboxStatusFilter)[keyof typeof InboxStatusFilter];

export const InboxSort = {
    UnansweredFirst: 'unanswered_first',
    Newest: 'newest',
    Oldest: 'oldest',
} as const;

export type InboxSort = (typeof InboxSort)[keyof typeof InboxSort];

export const InboxPostsFilter = {
    Commented: 'commented',
    All: 'all',
} as const;

export type InboxPostsFilter =
    (typeof InboxPostsFilter)[keyof typeof InboxPostsFilter];

export const INBOX_POSTS_FILTERS = Object.values(InboxPostsFilter);

export const InboxDateRange = {
    Last7Days: '7d',
    Last30Days: '30d',
    Last6Months: '6m',
    Last12Months: '12m',
} as const;

export type InboxDateRange =
    (typeof InboxDateRange)[keyof typeof InboxDateRange];

export const InboxResolveScope = {
    Message: 'message',
    Thread: 'thread',
    Conversation: 'conversation',
    All: 'all',
    Older: 'older',
} as const;

export type InboxResolveScope =
    (typeof InboxResolveScope)[keyof typeof InboxResolveScope];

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

export interface InboxDirectMessageDay {
    day: string;
    messages: InboxDirectMessage[];
}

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
    kind: typeof InboxConversationKind.Comment;
    post: InboxLinkedPost | null;
}

export interface InboxMentionConversation extends InboxConversationBase {
    kind: typeof InboxConversationKind.Mention;
    participant: InboxParticipant;
    post: InboxLinkedPost | null;
}

export interface InboxReviewConversation extends InboxConversationBase {
    kind: typeof InboxConversationKind.Review;
    participant: InboxParticipant;
    post: InboxLinkedPost | null;
    rating: number | null;
}

export interface InboxDirectConversation extends InboxConversationBase {
    kind: typeof InboxConversationKind.DirectMessage;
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
    'id' | 'post_id'
> {
    id: null;
    post_id: string;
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

export const InboxSyncErrorCategory = {
    MessagesUnavailable: 'messages_unavailable',
    PermissionMissing: 'permission_missing',
    Failing: 'failing',
} as const;

export type InboxSyncErrorCategory =
    (typeof InboxSyncErrorCategory)[keyof typeof InboxSyncErrorCategory];

export interface InboxSyncState {
    kind: InboxConversationKind;
    sync_error: InboxSyncErrorCategory | null;
    last_synced_at: string | null;
}

export interface InboxSyncError extends InboxSyncState {
    sync_error: InboxSyncErrorCategory;
}

export const InboxChannelNoticeType = {
    Reconnect: 'reconnect',
    SyncError: 'sync_error',
} as const;

export type InboxChannelNoticeType =
    (typeof InboxChannelNoticeType)[keyof typeof InboxChannelNoticeType];

export interface InboxReconnectNotice {
    type: typeof InboxChannelNoticeType.Reconnect;
    channel: InboxChannel;
    reason: InboxReconnectReason;
}

export interface InboxSyncErrorNotice {
    type: typeof InboxChannelNoticeType.SyncError;
    channel: InboxChannel;
    error: InboxSyncError;
}

/** What a channel's notice above the inbox asks: to reconnect it, or to look at why its sync stopped. */
export type InboxChannelNotice = InboxReconnectNotice | InboxSyncErrorNotice;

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

export const InboxScoreLevel = {
    GettingStarted: 'getting_started',
    FindingYourVoice: 'finding_your_voice',
    ReplyingRegularly: 'replying_regularly',
    ConversingConsistently: 'conversing_consistently',
    CommunityChampion: 'community_champion',
} as const;

export type InboxScoreLevel =
    (typeof InboxScoreLevel)[keyof typeof InboxScoreLevel];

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
    cannedResponses?: CannedResponse[];
}

export type InboxPageProp = keyof InboxPageProps;

export const ListStep = {
    Previous: -1,
    Next: 1,
} as const;

export type ListStep = (typeof ListStep)[keyof typeof ListStep];

export const InboxReplyWindowState = {
    None: 'none',
    Open: 'open',
    Closed: 'closed',
    Unavailable: 'unavailable',
} as const;

export type InboxReplyWindowState =
    (typeof InboxReplyWindowState)[keyof typeof InboxReplyWindowState];
