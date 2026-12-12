<script setup lang="ts" generic="Post extends AdminPost">
import { InfiniteScroll } from '@inertiajs/vue3';
import { computed } from 'vue';

import PostChannelCell from '@/components/admin/posts/PostChannelCell.vue';
import EmptyMessage from '@/components/admin/shared/EmptyMessage.vue';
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
import { blank, filled } from '@/lib/helpers';
import type { AdminPost } from '@/types/admin/posts';
import type { ScrollPage } from '@/types/admin/shared';

const props = defineProps<{
    posts?: ScrollPage<Post>;
    /** The scroll prop the next pages load into. */
    data: string;
    testIdPrefix: string;
    contentLabel: string;
    dateLabel: string;
    emptyMessage: string;
}>();

defineSlots<{
    content(props: { post: Post }): unknown;
    date(props: { post: Post }): unknown;
    actions(props: { post: Post }): unknown;
}>();

const isLoading = computed(() => blank(props.posts));

const rows = computed((): Post[] => {
    if (filled(props.posts)) {
        return props.posts.data;
    }

    return [];
});

const hasPosts = computed(() => filled(rows.value));

const bodyId = computed((): string => `${props.testIdPrefix}-body`);
const bodySelector = computed((): string => `#${bodyId.value}`);
</script>

<template>
    <Skeleton v-if="isLoading" class="h-80 w-full rounded-xl" :data-testid="`${testIdPrefix}-loading`" />

    <EmptyMessage v-else-if="!hasPosts" variant="page" :test-id="`${testIdPrefix}-empty`">
        {{ emptyMessage }}
    </EmptyMessage>

    <div v-else class="overflow-hidden rounded-xl border border-border bg-card">
        <InfiniteScroll :data="data" :items-element="bodySelector" preserve-url>
            <div class="overflow-x-auto">
                <Table :data-testid="`${testIdPrefix}-posts`">
                    <TableHeader>
                        <TableRow class="hover:bg-transparent">
                            <TableHead class="h-11 border-r-0 px-4 sm:px-5">Channel</TableHead>
                            <TableHead class="h-11 border-r-0 px-4">{{ contentLabel }}</TableHead>
                            <TableHead class="h-11 border-r-0 px-4">{{ dateLabel }}</TableHead>
                            <TableHead class="h-11 w-44 border-r-0 px-4">
                                <span class="sr-only">Actions</span>
                            </TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody :id="bodyId">
                        <TableRow
                            v-for="post in rows"
                            :key="post.id"
                            class="last:border-b-0"
                            :data-testid="`${testIdPrefix}-post-${post.id}`"
                        >
                            <TableCell class="border-r-0 px-4 py-3 align-top sm:px-5">
                                <PostChannelCell :post="post" />
                            </TableCell>
                            <TableCell class="max-w-md border-r-0 px-4 py-3 align-top text-sm whitespace-normal text-foreground">
                                <slot name="content" :post="post" />
                            </TableCell>
                            <TableCell class="border-r-0 px-4 py-3 align-top text-sm whitespace-nowrap text-muted-foreground">
                                <slot name="date" :post="post" />
                            </TableCell>
                            <TableCell class="border-r-0 px-4 py-3 align-top">
                                <div class="flex items-center justify-end gap-1.5">
                                    <slot name="actions" :post="post" />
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
</template>
