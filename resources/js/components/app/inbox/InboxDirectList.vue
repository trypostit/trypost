<script setup lang="ts">
import { InfiniteScroll } from '@inertiajs/vue3';

import InboxDirectCard from '@/components/app/inbox/InboxDirectCard.vue';
import { TableLoadMore } from '@/components/ui/table';
import type { InboxDirectConversation } from '@/types/app/inbox';

defineProps<{
    conversations: InboxDirectConversation[];
    selectedId: string | null;
}>();

const emit = defineEmits<{
    select: [conversation: InboxDirectConversation];
}>();

const selectConversation = (conversation: InboxDirectConversation): void => {
    emit('select', conversation);
};
</script>

<template>
    <div class="flex min-h-0 flex-col" data-testid="inbox-direct-message-list">
        <div
            class="mb-4 flex h-16 shrink-0 items-center border-b border-border md:-me-4 md:pe-4"
        >
            <h2 class="text-sm font-medium text-foreground max-md:text-base">
                {{ $t('inbox.direct_messages.title') }}
            </h2>
        </div>

        <div
            class="relative -me-4 min-h-0 flex-1 [scrollbar-width:thin] overflow-y-auto overscroll-contain pe-4 pb-4"
            data-testid="inbox-direct-message-items-scroller"
        >
            <InfiniteScroll
                data="conversations"
                items-element="#inbox-direct-message-items"
                preserve-url
            >
                <ul id="inbox-direct-message-items" class="flex flex-col gap-2">
                    <li
                        v-for="conversation in conversations"
                        :key="conversation.id"
                        data-testid="inbox-direct-message-item"
                    >
                        <InboxDirectCard
                            :conversation="conversation"
                            :selected="conversation.id === selectedId"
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
