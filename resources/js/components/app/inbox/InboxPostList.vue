<script setup lang="ts">
import { InfiniteScroll } from '@inertiajs/vue3';
import { IconLayoutSidebarLeftCollapse, IconStack2 } from '@tabler/icons-vue';
import { computed, useTemplateRef } from 'vue';

import InboxPostCard from '@/components/app/inbox/InboxPostCard.vue';
import InboxTooltip from '@/components/app/inbox/InboxTooltip.vue';
import { Button } from '@/components/ui/button';
import { TableLoadMore } from '@/components/ui/table';
import { inboxItemKey, isSameInboxItem } from '@/lib/app/inbox/filters';
import { blank } from '@/lib/helpers';
import type { InboxPostConversation } from '@/types/app/inbox';

const props = defineProps<{
    conversations: InboxPostConversation[];
    selected: InboxPostConversation | null;
    allPosts: boolean;
}>();

const emit = defineEmits<{
    select: [conversation: InboxPostConversation];
    toggleAllPosts: [];
    collapse: [];
}>();

const isEmpty = computed(() => blank(props.conversations));

const allPostsTooltipKey = computed((): string => {
    if (props.allPosts) {
        return 'inbox.posts.show_commented';
    }

    return 'inbox.posts.show_all';
});

const allPostsClass = computed((): string => {
    if (props.allPosts) {
        return 'bg-primary-selected text-primary-text hover:bg-primary-selected';
    }

    return 'text-muted-foreground';
});

const allPostsPressed = computed((): string => String(props.allPosts));

const emptyTitleKey = computed((): string => {
    if (props.allPosts) {
        return 'inbox.posts.empty_all_title';
    }

    return 'inbox.posts.empty_title';
});

const emptyDescriptionKey = computed((): string => {
    if (props.allPosts) {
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

const scroller = useTemplateRef<{ fetchNext: (options?: { onSuccess?: () => void }) => void }>('scroller');

/** Loads the next page of posts (the mobile navigator reached the last loaded one). */
const loadMore = (onLoaded: () => void): void => {
    scroller.value?.fetchNext({ onSuccess: onLoaded });
};

defineExpose({ loadMore });
</script>

<template>
    <div class="flex min-h-0 flex-col" data-testid="inbox-post-list">
        <div class="flex h-[33px] shrink-0 items-start justify-between gap-2">
            <h2 class="pt-0.5 text-sm leading-[21px] font-medium text-foreground max-md:pt-0 max-md:text-base max-md:leading-6">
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
                    data-testid="inbox-posts-collapse"
                    @click="collapseList"
                >
                    <IconLayoutSidebarLeftCollapse class="size-4 rtl:-scale-x-100" />
                </Button>
            </InboxTooltip>
            </div>
        </div>

        <div
            v-if="isEmpty"
            class="flex flex-col items-center gap-2 px-2 pt-8 pb-6 text-center"
            data-testid="inbox-posts-empty"
        >
            <p class="text-base leading-6 font-medium text-foreground">
                {{ $t(emptyTitleKey) }}
            </p>
            <p class="text-xs leading-[18px] text-muted-foreground">
                {{ $t(emptyDescriptionKey) }}
            </p>
        </div>

        <div
            v-else
            class="-me-4 min-h-0 flex-1 overflow-y-auto pe-4 pb-4"
            data-testid="inbox-post-items-scroller"
        >
            <InfiniteScroll
                ref="scroller"
                data="conversations"
                items-element="#inbox-post-items"
                preserve-url
            >
                <ul
                    id="inbox-post-items"
                    class="flex flex-col gap-2"
                >
                    <li
                        v-for="conversation in conversations"
                        :key="inboxItemKey(conversation)"
                        data-testid="inbox-post-item"
                    >
                        <InboxPostCard
                            :conversation="conversation"
                            :selected="isSameInboxItem(conversation, selected)"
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
