<script setup lang="ts">
import { IconExternalLink, IconEye } from '@tabler/icons-vue';
import { computed, ref } from 'vue';

import PostDialog from '@/components/admin/posts/PostDialog.vue';
import PostsTable from '@/components/admin/posts/PostsTable.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import date from '@/date';
import { countLabel, joinFilled, orDash } from '@/lib/admin/format';
import { postCreatedVia } from '@/lib/admin/publishing';
import { blank, filled } from '@/lib/helpers';
import { MISSING_VALUE } from '@/lib/utils';
import type { AdminPublishedPost } from '@/types/admin/posts';
import type { AdminDetailRow, ScrollPage } from '@/types/admin/shared';
import type { PlatformValue } from '@/types/platform';

const props = defineProps<{
    posts?: ScrollPage<AdminPublishedPost>;
    filters: { networks: PlatformValue[] };
}>();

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

const attachments = (post: AdminPublishedPost): string | null => {
    if (blank(post.media)) {
        return null;
    }

    return countLabel(post.media.length, 'attachment', 'attachments');
};

const postSummaryLine = (post: AdminPublishedPost): string =>
    joinFilled([post.content_type_label, attachments(post), `via ${postCreatedVia(post)}`]);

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
        <PostsTable
            :posts="posts"
            data="published"
            test-id-prefix="admin-published"
            content-label="Post"
            date-label="Published"
            :empty-message="emptyMessage"
        >
            <template #content="{ post }">
                <p class="line-clamp-2">{{ postText(post) }}</p>
                <p class="mt-1 text-xs text-muted-foreground">{{ postSummaryLine(post) }}</p>
            </template>
            <template #date="{ post }">
                <span :title="date.formatDateTime(post.published_at)">{{ publishedAgo(post) }}</span>
            </template>
            <template #actions="{ post }">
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
                <Button v-else-if="filled(post.platform_url)" variant="outline" size="sm" as-child>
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
            </template>
        </PostsTable>

        <PostDialog
            v-model:open="isPostDialogOpen"
            :post="viewedPost"
            :details="viewedPostDetails"
            test-id-prefix="admin-published-post"
        />
    </div>
</template>
