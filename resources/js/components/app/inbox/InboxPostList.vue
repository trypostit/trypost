<script setup lang="ts">
import { InfiniteScroll } from '@inertiajs/vue3';
import {
    IconCheck,
    IconChevronDown,
    IconLayoutSidebarLeftCollapse,
    IconMessages,
} from '@tabler/icons-vue';
import { computed, useTemplateRef } from 'vue';

import EmptyState from '@/components/app/EmptyState.vue';
import InboxListHeader from '@/components/app/inbox/InboxListHeader.vue';
import InboxPostCard from '@/components/app/inbox/InboxPostCard.vue';
import InboxTooltip from '@/components/app/inbox/InboxTooltip.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { TableLoadMore } from '@/components/ui/table';
import { postCardKey, isSamePostCard } from '@/lib/app/inbox/filters';
import { blank } from '@/lib/helpers';
import { INBOX_POSTS_FILTERS } from '@/types/app/inbox';
import type {
    InboxPostConversation,
    InboxPostsFilter,
} from '@/types/app/inbox';

const props = defineProps<{
    conversations: InboxPostConversation[];
    selected: InboxPostConversation | null;
    showsAllPosts: boolean;
    bordered?: boolean;
}>();

const emit = defineEmits<{
    select: [conversation: InboxPostConversation];
    changePostsFilter: [filter: InboxPostsFilter];
    collapse: [];
}>();

const isEmpty = computed(() => blank(props.conversations));

const postsFilter = computed((): InboxPostsFilter => {
    if (props.showsAllPosts) {
        return 'all';
    }

    return 'commented';
});

const isSelectedFilter = (filter: InboxPostsFilter): boolean =>
    filter === postsFilter.value;

const emptyTitleKey = computed((): string => {
    if (props.showsAllPosts) {
        return 'inbox.posts.empty_all_title';
    }

    return 'inbox.posts.empty_title';
});

const emptyDescriptionKey = computed((): string => {
    if (props.showsAllPosts) {
        return 'inbox.posts.empty_all_description';
    }

    return 'inbox.posts.empty_description';
});

const selectConversation = (conversation: InboxPostConversation): void => {
    emit('select', conversation);
};

const changePostsFilter = (filter: InboxPostsFilter): void => {
    emit('changePostsFilter', filter);
};

const collapseList = (): void => {
    emit('collapse');
};

const scroller = useTemplateRef<{
    fetchNext: (options?: { onSuccess?: () => void }) => void;
}>('scroller');

/** Loads the next page of posts (the mobile navigator reached the last loaded one). */
const loadMore = (onLoaded: () => void): void => {
    scroller.value?.fetchNext({ onSuccess: onLoaded });
};

defineExpose({ loadMore });
</script>

<template>
    <div
        class="flex min-h-0 flex-col"
        :class="{ 'md:border-e md:border-border-strong': bordered }"
        data-testid="inbox-post-list"
    >
        <InboxListHeader :title="$t('inbox.posts.title')">
            <DropdownMenu>
                <DropdownMenuTrigger as-child>
                    <Button
                        variant="ghost"
                        size="sm"
                        class="shrink-0 data-[state=open]:bg-accent"
                        data-testid="inbox-all-posts"
                    >
                        {{ $t(`inbox.posts.filter.${postsFilter}`) }}
                        <IconChevronDown class="size-4 text-muted-foreground" />
                    </Button>
                </DropdownMenuTrigger>
                <DropdownMenuContent
                    align="end"
                    data-testid="inbox-posts-filter-menu"
                >
                    <DropdownMenuItem
                        v-for="filter in INBOX_POSTS_FILTERS"
                        :key="filter"
                        :data-testid="`inbox-posts-filter-${filter}`"
                        @select="changePostsFilter(filter)"
                    >
                        <IconCheck
                            class="size-4"
                            :class="{ invisible: !isSelectedFilter(filter) }"
                        />
                        {{ $t(`inbox.posts.filter.${filter}`) }}
                    </DropdownMenuItem>
                </DropdownMenuContent>
            </DropdownMenu>
            <InboxTooltip :label="$t('inbox.posts.hide')">
                <Button
                    variant="ghost"
                    size="icon"
                    class="size-6 rounded-full text-muted-foreground md:hidden"
                    :aria-label="$t('inbox.posts.hide')"
                    aria-expanded="true"
                    data-testid="inbox-posts-hide"
                    @click="collapseList"
                >
                    <IconLayoutSidebarLeftCollapse
                        class="size-4 rtl:-scale-x-100"
                    />
                </Button>
            </InboxTooltip>
        </InboxListHeader>

        <EmptyState
            v-if="isEmpty"
            :icon="IconMessages"
            :title="$t(emptyTitleKey)"
            :description="$t(emptyDescriptionKey)"
            class="p-6"
            data-testid="inbox-posts-empty"
        />

        <div
            v-else
            class="-me-4 min-h-0 flex-1 [scrollbar-width:thin] overflow-y-auto overscroll-contain pe-4 pb-4 md:-me-3 md:pe-3"
            data-testid="inbox-post-items-scroller"
        >
            <InfiniteScroll
                ref="scroller"
                data="conversations"
                items-element="#inbox-post-items"
                preserve-url
            >
                <ul id="inbox-post-items" class="flex flex-col gap-1">
                    <li
                        v-for="conversation in conversations"
                        :key="postCardKey(conversation)"
                        data-testid="inbox-post-item"
                    >
                        <InboxPostCard
                            :conversation="conversation"
                            :selected="isSamePostCard(conversation, selected)"
                            @select="selectConversation"
                        />
                    </li>
                </ul>
                <template #next="{ loading }">
                    <TableLoadMore v-if="loading" />
                </template>
            </InfiniteScroll>
        </div>
    </div>
</template>
