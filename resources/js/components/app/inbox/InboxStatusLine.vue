<script setup lang="ts">
import { IconCircleCheck } from '@tabler/icons-vue';
import { computed } from 'vue';

import TransSlots from '@/components/app/TransSlots.vue';

const props = defineProps<{
    answeredCount: number;
    totalCount: number;
}>();

const everyCommentAnswered = computed((): boolean => {
    if (props.totalCount <= 0) {
        return false;
    }

    return props.answeredCount >= props.totalCount;
});
</script>

<template>
    <div
        class="flex min-w-0 items-center gap-3 text-xs leading-4.5 text-foreground max-md:text-sm max-md:leading-[21px]"
        data-testid="inbox-status-line"
    >
        <span
            v-if="everyCommentAnswered"
            class="flex min-w-0 items-center gap-1.5 max-md:shrink-0"
        >
            <IconCircleCheck class="size-4 shrink-0 text-success-text" />
            <span class="truncate">{{
                $tChoice('inbox.conversation.all_answered', totalCount, {
                    count: String(totalCount),
                })
            }}</span>
        </span>
        <TransSlots
            v-else
            :message="
                $tChoice('inbox.conversation.answered_of_total', totalCount)
            "
            class="truncate text-muted-foreground max-md:shrink-0"
        >
            <template #answered>
                <span class="font-medium text-foreground">{{
                    answeredCount
                }}</span>
            </template>
            <template #total>{{ totalCount }}</template>
        </TransSlots>
    </div>
</template>
