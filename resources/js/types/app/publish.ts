import type { RecurrenceFrequency } from '@/lib/app/recurrence';
import type {
    MetricsUnavailableReason,
    PublicationAnalyticsDetail,
} from '@/types/analytics';
import type { ContentTypeValue } from '@/types/app/content-type';
import type { MediaItem } from '@/types/app/media';
import type { PostOriginValue, PublishStatusValue, QueuePositionValue, ScheduleModeValue } from '@/types/app/post';
import type { VerifiedBadge } from '@/types/app/social-account';
import type { MissingPermissions } from '@/types/channel-permission';
import type { ErrorCategory } from '@/types/error-category';
import type { PlatformValue } from '@/types/platform';
import type { PostStatusValue } from '@/types/post-status';
import type { SocialAccountStatusValue } from '@/types/social-account-status';

export type PublishTab = 'queue' | 'approvals' | 'drafts' | 'sent';

export type PublishScope = 'all' | 'channel';

/** The ways the Publish page shows posts; the Instagram grid is not one of them. */
export const PUBLISH_VIEWS = ['list', 'calendar', 'board'] as const;

export type PublishView = (typeof PUBLISH_VIEWS)[number];

export type PublishCounts = Record<PublishTab, number>;

export interface PublishSocialAccount {
    id: string;
    platform: PlatformValue;
    display_name: string | null;
    username: string;
    display_label: string;
    avatar_url: string | null;
    verified_badge?: VerifiedBadge | null;
    handle_label?: string;
    has_posting_schedule?: boolean;
    timezone?: string;
    status?: SocialAccountStatusValue | null;
    /** The features the channel lacks a scope for (`ChannelPermissions::missing()`). */
    missing_permissions?: MissingPermissions;
    analytics_enabled: boolean;
    can_toggle_x_analytics: boolean;
}

export interface PublishChannel extends PublishSocialAccount {
    has_posting_schedule: boolean;
    posting_goal: number | null;
    sent_this_week: number;
    scheduled_this_week: number;
    has_grid: boolean;
}

export interface PostCardLabel {
    id: string;
    name: string;
    color: string;
}

export interface UnavailablePostMetrics {
    available: false;
    reason: MetricsUnavailableReason;
}

export type PostCardMetrics = PublicationAnalyticsDetail | UnavailablePostMetrics;

/** Why YouTube did not set the cover image of a live video as its thumbnail (`App\Enums\YouTube\ThumbnailWarning`). */
export type YouTubeThumbnailWarning = 'forbidden' | 'daily_limit' | 'invalid_image' | 'failed';

export interface PostCardFailure {
    category?: ErrorCategory | null;
    failed_at?: string | null;
}

export interface PostCard {
    id: string;
    content: string | null;
    status: PostStatusValue;
    publish_status: PublishStatusValue;
    social_account_id: string | null;
    social_account: PublishSocialAccount | null;
    platform: PlatformValue | null;
    content_type?: ContentTypeValue | null;
    meta?: Record<string, any> | null;
    platform_url?: string | null;
    error_message?: string | null;
    failure?: PostCardFailure | null;
    youtube_thumbnail_warning: YouTubeThumbnailWarning | null;
    /** YouTube did not take the subtitles of this video (`YouTubeSubtitles::hasWarning()`). */
    youtube_subtitles_warning: boolean;
    /** Facebook kept its own cover on this video instead of the image picked for it (`FacebookCover::hasWarning()`). */
    facebook_cover_warning: boolean;
    facebook_ai_label_warning: boolean;
    /** Instagram returned no media id, so the first comment did not go out (`InstagramPublisher::COMMENT_SKIPPED`). */
    instagram_comment_skipped: boolean;
    retry_at?: string | null;
    origin: PostOriginValue;
    created_at: string;
    updated_at: string;
    scheduled_at: string | null;
    schedule_mode?: ScheduleModeValue | null;
    approval_requested_at?: string | null;
    approval_queue_position?: QueuePositionValue | null;
    approved_at?: string | null;
    post_group_id?: string | null;
    group_posts_count?: number;
    recurrence_interval?: number | null;
    recurrence_frequency?: RecurrenceFrequency | null;
    recurrence_remaining?: number | null;
    recurrence_origin_at?: string | null;
    published_at: string | null;
    user: { name: string } | null;
    labels: PostCardLabel[];
    notes_count: number;
    media?: MediaItem[];
    can_delete: boolean;
    can_edit?: boolean;
    can_retry?: boolean;
    metrics?: PostCardMetrics | null;
}

export interface QueueItem {
    type: 'post' | 'slot';
    at: string;
    channel_id: string;
    post_id: string | null;
}

export interface QueueDay {
    date: string;
    items: QueueItem[];
}

export interface QueuePostPosition {
    canMoveToTop: boolean;
    canMoveUp: boolean;
    canMoveDown: boolean;
}

export interface PublishQueue {
    days: QueueDay[];
    pending: PostCard[];
    publishing: PostCard[];
    queueDays: number;
    maxQueueDays: number;
}

export interface QueueView {
    days: QueueDay[];
    posts: Record<string, PostCard>;
}

export interface ScrollPostCards {
    data: PostCard[];
    total: number;
}

export type PostCardMove = 'top' | 'up' | 'down';

export type PostScheduleAction = 'draft' | 'publish_now' | 'queue_next' | 'queue_top';

export type PostCardMenuAction =
    | 'publish_now'
    | 'move_top'
    | 'move_up'
    | 'move_down'
    | 'duplicate'
    | 'recurrence'
    | 'move_drafts'
    | 'details'
    | 'share_link'
    | 'copy_link'
    | 'delete';

export interface CalendarPost extends PostCard {
    calendar_at: string;
}

export type CalendarView = 'days' | 'week' | 'month';

export type CalendarStatus = 'all' | 'drafts' | 'scheduled' | 'sent';

export const CALENDAR_STATUSES: readonly CalendarStatus[] = [
    'all',
    'drafts',
    'scheduled',
    'sent',
];

export interface CalendarSlot {
    at: string;
    channel_id: string;
    queueable: boolean;
}

export interface UndatedDraft extends Omit<PostCard, 'scheduled_at'> {
    scheduled_at: null;
}

export interface ScrollUndatedDrafts {
    data: UndatedDraft[];
}
