import type { MediaType } from '@/lib/mediaType';
import type { BucketResolution, DateRange } from '@/types/analytics';
import type { ErrorCategory } from '@/types/error-category';
import type { PlatformValue } from '@/types/platform';
import type { SocialAccountStatusValue } from '@/types/social-account-status';

/** Mirrors `App\Enums\Post\CreatedVia`. */
export type PostCreatedVia = 'web' | 'api' | 'mcp' | 'repurpose';

/** Mirrors `App\Enums\Post\RetryCheck`. */
export type RetryCheck = 'instagram_comment' | 'pinterest_pin' | 'x_post' | 'linkedin_post' | 'linkedin_comment';

export interface ErrorCategoryCount {
    category: ErrorCategory;
    count: number;
}

export interface AdminPublishingPeriod extends DateRange {
    published: number;
    failed: number;
}

export interface AdminPublishingChart {
    resolution: BucketResolution;
    periods: AdminPublishingPeriod[];
}

export interface AdminPublishOutcomes {
    published: number;
    failed: number;
    failure_rate: number;
}

export interface AdminPublishingStats {
    chart: AdminPublishingChart;
    totals: AdminPublishOutcomes;
    networks: (AdminPublishOutcomes & { network: PlatformValue })[];
    top_errors: {
        platform: PlatformValue;
        network: PlatformValue;
        category: ErrorCategory;
        message: string;
        count: number;
    }[];
    categories: ErrorCategoryCount[];
    created_via: (AdminPublishOutcomes & { created_via: PostCreatedVia })[];
    content_types: (AdminPublishOutcomes & {
        platform: PlatformValue;
        platform_label: string;
        content_type: string;
        label: string;
    })[];
}

export interface AdminPost {
    id: string;
    platform: PlatformValue;
    channel_name: string | null;
    workspace_name: string | null;
    owner_id: string | null;
    owner_name: string | null;
    content_type: string | null;
    content_type_label: string | null;
    created_via: PostCreatedVia | null;
    content: string;
    media: { url: string | null; type: MediaType | null; mime_type: string | null }[];
}

export interface AdminPublishedPost extends AdminPost {
    published_at: string | null;
    deleted_on_network: boolean;
    platform_url: string | null;
}

export interface AdminFailedPost extends AdminPost {
    channel_status: SocialAccountStatusValue | null;
    error_message: string | null;
    error_category: ErrorCategory;
    error_context: Record<string, unknown> | null;
    scheduled_at: string | null;
    failed_at: string | null;
    retryable: boolean;
    retry_check: RetryCheck | null;
}
