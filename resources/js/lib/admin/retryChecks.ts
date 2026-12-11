import type { RetryCheck } from '@/types/admin/posts';

export interface RetryCheckCopy {
    title: string;
    description: string;
    confirm: string;
}

const RETRY_CHECK_COPY: Record<RetryCheck, RetryCheckCopy> = {
    instagram_comment: {
        title: 'Check the first comment on Instagram',
        description:
            'The post is live on Instagram and its first comment may be too. Retry only after checking that the comment is missing, or it will be posted twice.',
        confirm: 'The comment is missing, retry',
    },
    pinterest_pin: {
        title: 'Check the board on Pinterest',
        description:
            'Pinterest may have created this Pin without confirming it. Retry only after checking that the Pin is missing from the board, or it will be posted twice.',
        confirm: 'The Pin is missing, retry',
    },
};

export const retryCheckCopy = (check: RetryCheck): RetryCheckCopy => RETRY_CHECK_COPY[check];
