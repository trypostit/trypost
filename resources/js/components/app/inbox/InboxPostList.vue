<script setup lang="ts">
import { InfiniteScroll } from '@inertiajs/vue3';
import {
    IconLayoutSidebarLeftCollapse,
    IconMessages,
    IconStack2,
} from '@tabler/icons-vue';
import { computed, useTemplateRef } from 'vue';

import EmptyState from '@/components/app/EmptyState.vue';
import InboxPostCard from '@/components/app/inbox/InboxPostCard.vue';
import InboxTooltip from '@/components/app/inbox/InboxTooltip.vue';
import { Button } from '@/components/ui/button';
import { TableLoadMore } from '@/components/ui/table';
import { postCardKey, isSamePostCard } from '@/lib/app/inbox/filters';
import { blank } from '@/lib/helpers';
import type { InboxPostConversation } from '@/types/app/inbox';

const props = defineProps<{
    conversations: InboxPostConversation[];
    selected: InboxPostConversation | null;
    showsAllPosts: boolean;
}>();

const emit = defineEmits<{
    select: [conversation: InboxPostConversation];
    toggleAllPosts: [];
    collapse: [];
}>();

const isEmpty = computed(() => blank(props.conversations));

const allPostsTooltipKey = computed((): string => {
    if (props.showsAllPosts) {
        return 'inbox.posts.show_commented';
    }

    return 'inbox.posts.show_all';
});

const allPostsClass = computed((): string => {
    if (props.showsAllPosts) {
        return 'bg-primary-selected text-primary-text hover:bg-primary-selected';
    }

    return 'text-muted-foreground';
});

const allPostsPressed = computed((): string => String(props.showsAllPosts));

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

const toggleAllPosts = (): void => {
    emit('toggleAllPosts');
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
    <div class="flex min-h-0 flex-col" data-testid="inbox-post-list">
        <div class="flex h-12 shrink-0 items-center justify-between gap-2">
            <h2 class="text-sm font-medium text-foreground max-md:text-base">
                {{ $t('inbox.posts.title') }}
            </h2>
            <div class="flex items-center gap-1">
                <InboxTooltip :label="$t(allPostsTooltipKey)">
                    <Button
                        variant="ghost"
                        size="icon"
                        class="size-6 rounded-full"
                        :class="allPostsClass"
                        :aria-label="$t('inbox.posts.show_all')"
                        :aria-pressed="allPostsPressed"
                        data-testid="inbox-all-posts"
                        @click="toggleAllPosts"
                    >
                        <IconStack2 class="size-4" />
                    </Button>
                </InboxTooltip>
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
            </div>
        </div>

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
            class="-me-4 min-h-0 flex-1 [scrollbar-width:thin] overflow-y-auto overscroll-contain pe-4 pb-4"
            data-testid="inbox-post-items-scroller"
        >
            <InfiniteScroll
                ref="scroller"
                data="conversations"
                items-element="#inbox-post-items"
                preserve-url
            >
                <ul id="inbox-post-items" class="flex flex-col gap-2">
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
