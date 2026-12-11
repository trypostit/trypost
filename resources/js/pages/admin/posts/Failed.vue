<script setup lang="ts">
import { Head, InfiniteScroll, Link, router } from '@inertiajs/vue3';
import { IconEye, IconRefresh } from '@tabler/icons-vue';
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';

import FailedPostDialog from '@/components/admin/posts/FailedPostDialog.vue';
import EmptyMessage from '@/components/admin/shared/EmptyMessage.vue';
import NetworkFilter from '@/components/NetworkFilter.vue';
import PlatformLogo from '@/components/PlatformLogo.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableLoadMore,
    TableRow,
} from '@/components/ui/table';
import date from '@/date';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { channelDisplayName } from '@/lib/admin/channels';
import { errorCategoryLabel } from '@/lib/admin/errorCategories';
import { firstError, joinFilled } from '@/lib/admin/format';
import { createdViaLabel } from '@/lib/admin/publishing';
import { blank, filled, transform } from '@/lib/helpers';
import { formatFullNumber, MISSING_VALUE } from '@/lib/utils';
import { index as failedIndex } from '@/routes/admin/posts/failed';
import { store as retryStore } from '@/routes/admin/posts/retry';
import { show as userShow } from '@/routes/admin/users';
import type { AdminFailedPost, ErrorCategory, RetryCheck } from '@/types/admin/posts';
import type { ScrollPage } from '@/types/admin/shared';
import type { PlatformValue } from '@/types/platform';
import { isConnectionLost } from '@/types/social-account-status';

const props = defineProps<{
    posts: ScrollPage<AdminFailedPost>;
    networks: PlatformValue[];
    categories: { category: ErrorCategory; count: number }[];
    filters: { networks: PlatformValue[]; category: ErrorCategory | null };
}>();

const selectedNetworks = ref<PlatformValue[]>([...props.filters.networks]);
const selectedCategory = ref<ErrorCategory | null>(props.filters.category);

const filterQuery = (): { networks: PlatformValue[]; category?: ErrorCategory } => {
    if (filled(selectedCategory.value)) {
        return {
            networks: selectedNetworks.value,
            category: selectedCategory.value,
        };
    }

    return { networks: selectedNetworks.value };
};

const reload = (): void => {
    router.get(failedIndex.url(), filterQuery(), {
        preserveScroll: true,
        preserveState: true,
        replace: true,
        only: ['posts', 'categories', 'filters'],
        reset: ['posts'],
    });
};

watch(selectedNetworks, reload, { deep: true });

const selectCategory = (category: ErrorCategory | null): void => {
    selectedCategory.value = category;
    reload();
};

const totalFailed = computed(() =>
    props.categories.reduce((sum, category) => sum + category.count, 0),
);

/** The picked category stays at 0 when a network filter empties it, so a chip is always lit for what the list shows. */
const categoryCounts = computed((): { category: ErrorCategory; count: number }[] => {
    const category = selectedCategory.value;

    if (!filled(category)) {
        return props.categories;
    }

    if (props.categories.some((counted) => counted.category === category)) {
        return props.categories;
    }

    return [...props.categories, { category, count: 0 }];
});

type CategoryChip = { category: ErrorCategory | null; label: string; count: string };

const categoryChips = computed((): CategoryChip[] => [
    { category: null, label: 'All', count: formatFullNumber(totalFailed.value) },
    ...categoryCounts.value.map(({ category, count }) => ({
        category,
        label: errorCategoryLabel(category),
        count: formatFullNumber(count),
    })),
]);

const chipTestId = (category: ErrorCategory | null): string => {
    if (blank(category)) {
        return 'admin-failed-category-all';
    }

    return `admin-failed-category-${category}`;
};

const isPicked = (category: ErrorCategory | null): boolean =>
    selectedCategory.value === category;

const chipClass = (category: ErrorCategory | null): string => {
    if (isPicked(category)) {
        return 'border-foreground bg-foreground text-background';
    }

    return 'border-border bg-card text-foreground hover:bg-muted';
};

const chipCountClass = (category: ErrorCategory | null): string => {
    if (isPicked(category)) {
        return 'text-background/70';
    }

    return 'text-muted-foreground';
};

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

const hasPosts = computed(() => filled(props.posts.data));

const failuresLabel = computed((): string => {
    if (filled(props.filters.category)) {
        return `${errorCategoryLabel(props.filters.category)} failures`;
    }

    return 'failed posts';
});

const emptyMessage = computed((): string => {
    if (filled(props.filters.networks)) {
        return `No ${failuresLabel.value} on these networks.`;
    }

    return `No ${failuresLabel.value}.`;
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
    <Head title="Failed posts" />

    <AdminLayout
        title="Failed posts"
        description="Posts a network refused, across every workspace, the latest first. Retry one once the cause is fixed."
    >
        <template #actions>
            <NetworkFilter
                v-model="selectedNetworks"
                :networks="networks"
                test-id="admin-failed-network"
                sheet-below-sm
            />
        </template>

        <div
            class="mb-4 flex flex-wrap gap-2"
            data-testid="admin-failed-categories"
        >
            <button
                v-for="chip in categoryChips"
                :key="chipTestId(chip.category)"
                type="button"
                class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1 text-sm transition-colors"
                :class="chipClass(chip.category)"
                :aria-pressed="isPicked(chip.category)"
                :data-testid="chipTestId(chip.category)"
                @click="selectCategory(chip.category)"
            >
                {{ chip.label }}
                <span
                    class="tabular-nums"
                    :class="chipCountClass(chip.category)"
                    >{{ chip.count }}</span
                >
            </button>
        </div>

        <EmptyMessage
            v-if="!hasPosts"
            variant="page"
            test-id="admin-failed-empty"
        >
            {{ emptyMessage }}
        </EmptyMessage>

        <div
            v-else
            class="overflow-hidden rounded-xl border border-border bg-card"
        >
            <InfiniteScroll
                data="posts"
                items-element="#admin-failed-body"
                preserve-url
            >
                <div class="overflow-x-auto">
                    <Table data-testid="admin-failed-posts">
                        <TableHeader>
                            <TableRow class="hover:bg-transparent">
                                <TableHead class="h-11 border-r-0 px-4 sm:px-5">
                                    Channel
                                </TableHead>
                                <TableHead class="h-11 border-r-0 px-4">
                                    Error
                                </TableHead>
                                <TableHead class="h-11 border-r-0 px-4">
                                    Failed
                                </TableHead>
                                <TableHead class="h-11 w-44 border-r-0 px-4">
                                    <span class="sr-only">Actions</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody id="admin-failed-body">
                            <TableRow
                                v-for="post in posts.data"
                                :key="post.id"
                                class="last:border-b-0"
                                :data-testid="`admin-failed-post-${post.id}`"
                            >
                                <TableCell
                                    class="border-r-0 px-4 py-3 align-top sm:px-5"
                                >
                                    <div class="flex min-w-0 items-start gap-3">
                                        <PlatformLogo
                                            :platform="post.platform"
                                            size="xs"
                                            class="mt-0.5"
                                        />
                                        <div class="grid min-w-0">
                                            <span
                                                class="truncate text-sm font-emphasis text-foreground"
                                                >{{
                                                    channelDisplayName(
                                                        post.channel_name,
                                                        post.platform,
                                                    )
                                                }}</span
                                            >
                                            <span
                                                class="truncate text-xs text-muted-foreground"
                                                >{{ post.workspace_name }}</span
                                            >
                                            <Link
                                                v-if="filled(post.owner_id)"
                                                :href="
                                                    userShow.url(post.owner_id)
                                                "
                                                class="truncate text-xs text-muted-foreground underline-offset-2 hover:text-foreground hover:underline"
                                                >{{ post.owner_name }}</Link
                                            >
                                        </div>
                                    </div>
                                </TableCell>
                                <TableCell
                                    class="max-w-md border-r-0 px-4 py-3 align-top text-sm whitespace-normal text-foreground"
                                >
                                    <div class="flex flex-col gap-1">
                                        <Badge
                                            variant="destructive-subtle"
                                            class="w-fit"
                                            >{{
                                                errorCategoryLabel(
                                                    post.error_category,
                                                )
                                            }}</Badge
                                        >
                                        <p class="line-clamp-2">
                                            {{ post.error_message }}
                                        </p>
                                        <p
                                            class="text-xs text-muted-foreground"
                                        >
                                            {{ postSummaryLine(post) }}
                                        </p>
                                    </div>
                                </TableCell>
                                <TableCell
                                    class="border-r-0 px-4 py-3 align-top text-sm whitespace-nowrap text-muted-foreground"
                                    :title="date.formatDateTime(post.failed_at)"
                                >
                                    {{ failedAgo(post) }}
                                </TableCell>
                                <TableCell
                                    class="border-r-0 px-4 py-3 align-top"
                                >
                                    <div
                                        class="flex items-center justify-end gap-1.5"
                                    >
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
                                    </div>
                                </TableCell>
                            </TableRow>
                        </TableBody>
                    </Table>
                </div>

                <template #next="{ loading }">
                    <TableLoadMore v-if="loading" />
                </template>
            </InfiniteScroll>
        </div>
    </AdminLayout>

    <FailedPostDialog v-model:open="isPostDialogOpen" :post="viewedPost" />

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
</template>
