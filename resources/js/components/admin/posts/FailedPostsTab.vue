<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { IconEye, IconRefresh } from '@tabler/icons-vue';
import { computed, ref } from 'vue';
import { toast } from 'vue-sonner';

import PostDialog from '@/components/admin/posts/PostDialog.vue';
import PostsTable from '@/components/admin/posts/PostsTable.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import date from '@/date';
import { channelStatusLabel } from '@/lib/admin/channels';
import { errorCategoryLabel } from '@/lib/admin/errorCategories';
import { firstError, joinFilled, orDash } from '@/lib/admin/format';
import { createdViaLabel, postCreatedVia } from '@/lib/admin/publishing';
import { blank, filled, transform } from '@/lib/helpers';
import { MISSING_VALUE } from '@/lib/utils';
import { store as retryStore } from '@/routes/admin/posts/retry';
import type { AdminFailedPost, RetryCheck } from '@/types/admin/posts';
import type { AdminDetailRow, ScrollPage } from '@/types/admin/shared';
import type { ErrorCategory } from '@/types/error-category';
import type { PlatformValue } from '@/types/platform';
import { isConnectionLost } from '@/types/social-account-status';

const props = defineProps<{
    posts?: ScrollPage<AdminFailedPost>;
    filters: { networks: PlatformValue[]; categories: ErrorCategory[] };
}>();

const isChannelGone = (post: AdminFailedPost): boolean =>
    blank(post.channel_status);

const mustReconnect = (post: AdminFailedPost): boolean => isConnectionLost(post.channel_status);

const postSummaryLine = (post: AdminFailedPost): string =>
    joinFilled([
        post.content_type_label,
        transform(
            post.scheduled_at,
            (scheduledAt) => `scheduled ${date.formatDateTime(scheduledAt)}`,
        ),
        transform(
            post.created_via,
            (createdVia) => `via ${createdViaLabel(createdVia)}`,
        ),
    ]);

const failedAgo = (post: AdminFailedPost): string => {
    if (filled(post.failed_at)) {
        return date.diffForHumans(post.failed_at);
    }

    return MISSING_VALUE;
};

/** Kept after the dialog closes, so the post holds while it animates out. */
const viewedPost = ref<AdminFailedPost | null>(null);
const isPostDialogOpen = ref(false);

const viewPost = (post: AdminFailedPost): void => {
    viewedPost.value = post;
    isPostDialogOpen.value = true;
};

const viewedPostDetails = computed((): AdminDetailRow[] => {
    const post = viewedPost.value;

    if (!filled(post)) {
        return [];
    }

    return [
        { key: 'type', label: 'Post type', value: orDash(post.content_type_label) },
        { key: 'via', label: 'Created via', value: postCreatedVia(post) },
        { key: 'scheduled', label: 'Scheduled for', value: date.formatDateTime(post.scheduled_at) },
        { key: 'failed', label: 'Failed', value: date.formatDateTime(post.failed_at) },
        { key: 'channel', label: 'Channel status', value: channelStatusLabel(post.channel_status) },
    ];
});

const viewedPostContext = computed((): string => {
    const context = transform(viewedPost.value, (post) => post.error_context);

    if (filled(context)) {
        return JSON.stringify(context, null, 2);
    }

    return '{}';
});


const emptyMessage = computed((): string => {
    if (filled(props.filters.categories)) {
        return 'No failed posts for these causes.';
    }

    if (filled(props.filters.networks)) {
        return 'No failed posts on these networks.';
    }

    return 'No failed posts.';
});

const retryingId = ref<string | null>(null);
const confirmingPost = ref<AdminFailedPost | null>(null);
const RETRY_CHECK_COPY: Record<RetryCheck, { title: string; description: string; confirm: string }> = {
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
    x_post: {
        title: 'Check the post on X',
        description:
            'X never answered when TryPost sent this post, so it may be live. Retry only after checking that it is missing on X, or it will be posted twice.',
        confirm: 'The post is missing, retry',
    },
    linkedin_post: {
        title: 'Check the post on LinkedIn',
        description:
            'LinkedIn may have created this post without confirming it. Retry only after checking that it is missing on the profile or Page, or it will be posted twice.',
        confirm: 'The post is missing, retry',
    },
    linkedin_comment: {
        title: 'Check the comment on LinkedIn',
        description:
            'The post is live on LinkedIn and its comment may be too. Retry only after checking that the comment is missing, or it will be posted twice.',
        confirm: 'The comment is missing, retry',
    },
};

const confirmingCheck = ref<RetryCheck>('instagram_comment');
const confirmCopy = computed(() => RETRY_CHECK_COPY[confirmingCheck.value]);

const isConfirmDialogOpen = computed({
    get: (): boolean => filled(confirmingPost.value),
    set: (open: boolean): void => {
        if (!open) {
            confirmingPost.value = null;
        }
    },
});

const sendRetry = (
    post: AdminFailedPost,
    networkChecked: boolean,
): void => {
    router.post(
        retryStore.url(post.id),
        { network_checked: networkChecked },
        {
            preserveScroll: true,
            onStart: () => {
                retryingId.value = post.id;
            },
            onFinish: () => {
                retryingId.value = null;
                confirmingPost.value = null;
            },
            onSuccess: () => {
                toast.success('Retry queued');
            },
            onError: (errors) => {
                toast.error(firstError(errors, 'Could not retry this post.'));
            },
        },
    );
};

const retry = (post: AdminFailedPost): void => {
    if (filled(post.retry_check)) {
        confirmingCheck.value = post.retry_check;
        confirmingPost.value = post;

        return;
    }

    sendRetry(post, false);
};

const closeConfirmDialog = (): void => {
    confirmingPost.value = null;
};

const confirmRetry = (): void => {
    const post = confirmingPost.value;

    if (filled(post)) {
        sendRetry(post, true);
    }
};

const isRetrying = (post: AdminFailedPost): boolean =>
    retryingId.value === post.id;
const isRetryingAny = computed(() => filled(retryingId.value));
</script>

<template>
    <div class="flex flex-col gap-4">
        <PostsTable
            :posts="posts"
            data="failed"
            test-id-prefix="admin-failed"
            content-label="Error"
            date-label="Failed"
            :empty-message="emptyMessage"
        >
            <template #content="{ post }">
                <div class="flex flex-col gap-1">
                    <Badge variant="destructive-subtle" class="w-fit">{{ errorCategoryLabel(post.error_category) }}</Badge>
                    <p class="line-clamp-2">{{ post.error_message }}</p>
                    <p class="text-xs text-muted-foreground">{{ postSummaryLine(post) }}</p>
                </div>
            </template>
            <template #date="{ post }">
                <span :title="date.formatDateTime(post.failed_at)">{{ failedAgo(post) }}</span>
            </template>
            <template #actions="{ post }">
                <Button
                    variant="ghost"
                    size="sm"
                    :data-testid="`admin-view-post-${post.id}`"
                    @click="viewPost(post)"
                >
                    <IconEye class="size-4" />
                    View
                </Button>
                <Badge
                    v-if="isChannelGone(post)"
                    variant="secondary"
                    title="The channel was disconnected and deleted."
                    >Channel gone</Badge
                >
                <Badge
                    v-else-if="mustReconnect(post)"
                    variant="warning"
                    title="The channel must be reconnected before a retry can work."
                    >Reconnect</Badge
                >
                <Button
                    v-else-if="post.retryable"
                    variant="outline"
                    size="sm"
                    :loading="isRetrying(post)"
                    :data-testid="`admin-retry-post-${post.id}`"
                    @click="retry(post)"
                >
                    <IconRefresh class="size-4" />
                    Retry
                </Button>
            </template>
        </PostsTable>

        <PostDialog
            v-model:open="isPostDialogOpen"
            :post="viewedPost"
            :details="viewedPostDetails"
            test-id-prefix="admin-failed-post"
        >
            <template v-if="viewedPost" #summary>
                <section class="flex flex-col gap-2">
                    <Badge variant="destructive-subtle" class="w-fit">{{
                        errorCategoryLabel(viewedPost.error_category)
                    }}</Badge>
                    <p class="text-sm text-foreground">{{ viewedPost.error_message }}</p>
                </section>
            </template>
            <template #footer>
                <details class="group">
                    <summary
                        class="cursor-pointer text-xs font-medium text-muted-foreground hover:text-foreground"
                    >
                        What the network answered
                    </summary>
                    <pre
                        class="mt-2 max-h-64 overflow-auto rounded-xl bg-muted px-4 py-3 font-mono text-[11px] text-foreground"
                    >{{ viewedPostContext }}</pre>
                </details>
            </template>
        </PostDialog>

        <Dialog v-model:open="isConfirmDialogOpen">
            <DialogContent data-testid="admin-retry-check-dialog" class="gap-0 p-0 sm:max-w-lg">
                <div class="flex flex-col gap-1.5 px-8 pt-7 pb-5">
                    <DialogTitle class="font-sans text-base font-emphasis">
                        {{ confirmCopy.title }}
                    </DialogTitle>
                    <DialogDescription class="text-sm text-muted-foreground">
                        {{ confirmCopy.description }}
                    </DialogDescription>
                </div>
                <DialogFooter class="mx-2 mb-2">
                    <Button
                        variant="ghost"
                        data-testid="admin-retry-check-cancel"
                        @click="closeConfirmDialog"
                    >
                        Cancel
                    </Button>
                    <Button
                        data-testid="admin-retry-check-confirm"
                        :loading="isRetryingAny"
                        @click="confirmRetry"
                    >
                        {{ confirmCopy.confirm }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </div>
</template>
