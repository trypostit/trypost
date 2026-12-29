<script setup lang="ts">
import { InfiniteScroll } from '@inertiajs/vue3';

import InboxDirectCard from '@/components/app/inbox/InboxDirectCard.vue';
import InboxListHeader from '@/components/app/inbox/InboxListHeader.vue';
import { TableLoadMore } from '@/components/ui/table';
import type { InboxDirectConversation } from '@/types/app/inbox';

const props = defineProps<{
    conversations: InboxDirectConversation[];
    selectedId: string | null;
}>();

const emit = defineEmits<{
    select: [conversation: InboxDirectConversation];
}>();

const isSelected = (conversation: InboxDirectConversation): boolean =>
    conversation.id === props.selectedId;

const selectConversation = (conversation: InboxDirectConversation): void => {
    emit('select', conversation);
};
</script>

<template>
    <div class="flex min-h-0 flex-col" data-testid="inbox-direct-message-list">
        <InboxListHeader :title="$t('inbox.direct_messages.title')" />

        <div
            class="-me-4 min-h-0 flex-1 [scrollbar-width:thin] overflow-y-auto overscroll-contain pe-4 pb-4 md:-me-3 md:pe-3"
            data-testid="inbox-direct-message-items-scroller"
        >
            <InfiniteScroll
                data="conversations"
                items-element="#inbox-direct-message-items"
                preserve-url
            >
                <ul id="inbox-direct-message-items" class="flex flex-col gap-1">
                    <li
                        v-for="conversation in conversations"
                        :key="conversation.id"
                        data-testid="inbox-direct-message-item"
                    >
                        <InboxDirectCard
                            :conversation="conversation"
                            :selected="isSelected(conversation)"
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
