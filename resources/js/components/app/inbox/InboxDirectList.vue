<script setup lang="ts">
import { InfiniteScroll } from '@inertiajs/vue3';

import InboxDirectCard from '@/components/app/inbox/InboxDirectCard.vue';
import { TableLoadMore } from '@/components/ui/table';
import type { InboxConversation } from '@/types/app/inbox';

defineProps<{
    conversations: InboxConversation[];
    selectedId: string | null;
}>();

const emit = defineEmits<{
    select: [conversation: InboxConversation];
}>();

const selectConversation = (conversation: InboxConversation): void => {
    emit('select', conversation);
};
</script>

<template>
    <div class="flex min-h-0 flex-col" data-testid="inbox-dm-list">
        <div class="flex h-[33px] shrink-0 items-start">
            <h2 class="pt-0.5 text-sm leading-[21px] font-medium text-foreground max-md:pt-0 max-md:text-base max-md:leading-6">
                {{ $t('inbox.direct.title') }}
            </h2>
        </div>

        <div class="relative -me-4 min-h-0 flex-1 overflow-y-auto pe-4 pb-4">
            <InfiniteScroll data="conversations" items-element="#inbox-dm-items" preserve-url>
                <ul id="inbox-dm-items" class="flex flex-col gap-2">
                    <li v-for="conversation in conversations" :key="conversation.id" data-testid="inbox-dm-item">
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
