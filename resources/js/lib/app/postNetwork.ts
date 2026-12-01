import { PublishStatus } from '@/types/app/post';
import type { PostCard } from '@/types/app/publish';
import { PostStatus } from '@/types/post-status';

/** Whether the network deleted the post after it was published. */
export const isDeletedOnNetwork = (post: PostCard): boolean =>
    post.status === PostStatus.Published &&
    post.publish_status === PublishStatus.Deleted;

/** The post's link on the network, none once the network deleted it. */
export const postPermalink = (post: PostCard): string | null =>
    isDeletedOnNetwork(post) ? null : (post.platform_url ?? null);
