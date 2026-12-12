<script setup lang="ts">
import { InfiniteScroll, Link } from '@inertiajs/vue3';
import { IconExternalLink, IconEye } from '@tabler/icons-vue';
import { computed, ref } from 'vue';

import PostDialog from '@/components/admin/posts/PostDialog.vue';
import EmptyMessage from '@/components/admin/shared/EmptyMessage.vue';
import PlatformLogo from '@/components/PlatformLogo.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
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
import { channelDisplayName } from '@/lib/admin/channels';
import { joinFilled, orDash } from '@/lib/admin/format';
import { createdViaLabel } from '@/lib/admin/publishing';
import { blank, filled, transform } from '@/lib/helpers';
import { MISSING_VALUE } from '@/lib/utils';
import { show as userShow } from '@/routes/admin/users';
import type { AdminPublishedPost } from '@/types/admin/posts';
import type { AdminDetailRow, ScrollPage } from '@/types/admin/shared';
import type { PlatformValue } from '@/types/platform';

const props = defineProps<{
    posts?: ScrollPage<AdminPublishedPost>;
    filters: { networks: PlatformValue[] };
}>();

const isLoading = computed(() => blank(props.posts));

const rows = computed((): AdminPublishedPost[] => {
    if (filled(props.posts)) {
        return props.posts.data;
    }

    return [];
});

const hasPosts = computed(() => filled(rows.value));

const emptyMessage = computed((): string => {
    if (filled(props.filters.networks)) {
        return 'No published posts on these networks.';
    }

    return 'No published posts.';
});

const postText = (post: AdminPublishedPost): string => {
    if (filled(post.content)) {
        return post.content;
    }

    return 'No text.';
};

const mediaCount = (post: AdminPublishedPost): string | null => {
    if (blank(post.media)) {
        return null;
    }

    const count = post.media.length;

    if (count === 1) {
        return '1 attachment';
    }

    return `${count} attachments`;
};

const postSummaryLine = (post: AdminPublishedPost): string =>
    joinFilled([
        post.content_type_label,
        mediaCount(post),
        transform(
            post.created_via,
            (createdVia) => `via ${createdViaLabel(createdVia)}`,
        ),
    ]);

const publishedAgo = (post: AdminPublishedPost): string => {
    if (filled(post.published_at)) {
        return date.diffForHumans(post.published_at);
    }

    return MISSING_VALUE;
};

/** Kept after the dialog closes, so the post holds while it animates out. */
const viewedPost = ref<AdminPublishedPost | null>(null);
const isPostDialogOpen = ref(false);

const viewPost = (post: AdminPublishedPost): void => {
    viewedPost.value = post;
    isPostDialogOpen.value = true;
};

const postCreatedVia = (post: AdminPublishedPost): string => {
    if (filled(post.created_via)) {
        return createdViaLabel(post.created_via);
    }

    return MISSING_VALUE;
};

const viewedPostDetails = computed((): AdminDetailRow[] => {
    const post = viewedPost.value;

    if (!filled(post)) {
        return [];
    }

    return [
        { key: 'type', label: 'Post type', value: orDash(post.content_type_label) },
        { key: 'via', label: 'Created via', value: postCreatedVia(post) },
        { key: 'published', label: 'Published', value: date.formatDateTime(post.published_at) },
    ];
});
</script>

<template>
    <div class="flex flex-col gap-4">
        <Skeleton v-if="isLoading" class="h-80 w-full rounded-xl" data-testid="admin-published-loading" />

        <EmptyMessage
            v-else-if="!hasPosts"
            variant="page"
            test-id="admin-published-empty"
        >
            {{ emptyMessage }}
        </EmptyMessage>

        <div
            v-else
            class="overflow-hidden rounded-xl border border-border bg-card"
        >
            <InfiniteScroll
                data="published"
                items-element="#admin-published-body"
                preserve-url
            >
                <div class="overflow-x-auto">
                    <Table data-testid="admin-published-posts">
                        <TableHeader>
                            <TableRow class="hover:bg-transparent">
                                <TableHead class="h-11 border-r-0 px-4 sm:px-5">
                                    Channel
                                </TableHead>
                                <TableHead class="h-11 border-r-0 px-4">
                                    Post
                                </TableHead>
                                <TableHead class="h-11 border-r-0 px-4">
                                    Published
                                </TableHead>
                                <TableHead class="h-11 w-44 border-r-0 px-4">
                                    <span class="sr-only">Actions</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody id="admin-published-body">
                            <TableRow
                                v-for="post in rows"
                                :key="post.id"
                                class="last:border-b-0"
                                :data-testid="`admin-published-post-${post.id}`"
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
                                        <p class="line-clamp-2">
                                            {{ postText(post) }}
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
                                    :title="date.formatDateTime(post.published_at)"
                                >
                                    {{ publishedAgo(post) }}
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
                                            :data-testid="`admin-view-published-post-${post.id}`"
                                            @click="viewPost(post)"
                                        >
                                            <IconEye class="size-4" />
                                            View
                                        </Button>
                                        <Badge
                                            v-if="post.deleted_on_network"
                                            variant="secondary"
                                            title="The network deleted this post after it was published."
                                            >Deleted</Badge
                                        >
                                        <Button
                                            v-else-if="filled(post.platform_url)"
                                            variant="outline"
                                            size="sm"
                                            as-child
                                        >
                                            <a
                                                :href="post.platform_url"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                :data-testid="`admin-open-published-post-${post.id}`"
                                            >
                                                <IconExternalLink class="size-4" />
                                                Open
                                            </a>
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

        <PostDialog
            v-model:open="isPostDialogOpen"
            :post="viewedPost"
            :details="viewedPostDetails"
            test-id-prefix="admin-published-post"
        >
            <template v-if="viewedPost" #footer>
                <a
                    v-if="filled(viewedPost.platform_url)"
                    :href="viewedPost.platform_url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex w-fit items-center gap-1.5 text-sm text-muted-foreground underline-offset-2 hover:text-foreground hover:underline"
                >
                    <IconExternalLink class="size-4" />
                    Open on the network
                </a>
            </template>
        </PostDialog>
    </div>
</template>
