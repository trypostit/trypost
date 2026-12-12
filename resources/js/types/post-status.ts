/** Mirrors `App\Enums\Post\Status`. */
export const PostStatus = {
    Draft: 'draft',
    PendingApproval: 'pending_approval',
    Scheduled: 'scheduled',
    Publishing: 'publishing',
    Published: 'published',
    Failed: 'failed',
} as const;

export type PostStatusValue = (typeof PostStatus)[keyof typeof PostStatus];
