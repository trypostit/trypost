import type { ErrorCategory } from '@/types/error-category';

const ERROR_CATEGORY_LABELS: Record<ErrorCategory, string> = {
    unknown: 'Unknown',
    server_error: 'Server error',
    content_policy: 'Content policy',
    timeout: 'Timeout',
    rate_limit: 'Rate limit',
    media_format: 'Media format',
    token_expired: 'Token expired',
    permission: 'Permission',
    platform_unavailable: 'Network down',
    job_failed: 'Job failed',
    refused: 'Refused',
    insufficient_balance: 'Insufficient balance',
    daily_limit: 'Daily limit',
    channel_over_plan: 'Channel over plan',
};

export const errorCategoryLabel = (category: ErrorCategory): string => ERROR_CATEGORY_LABELS[category];
