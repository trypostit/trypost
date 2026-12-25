/** Mirrors `App\Exceptions\Social\ErrorCategory`. */
export type ErrorCategory =
    | 'unknown'
    | 'server_error'
    | 'content_policy'
    | 'timeout'
    | 'rate_limit'
    | 'media_format'
    | 'token_expired'
    | 'permission'
    | 'platform_unavailable'
    | 'job_failed'
    | 'refused'
    | 'insufficient_balance'
    | 'daily_limit'
    | 'channel_over_plan';
