<script setup lang="ts">
import { computed } from 'vue';

import { Badge } from '@/components/ui/badge';
import { InboxReviewReplyState } from '@/types/app/inbox';

const props = defineProps<{
    state: InboxReviewReplyState;
}>();

const isShown = computed(() => props.state !== InboxReviewReplyState.Approved);

const isRejected = computed(
    () => props.state === InboxReviewReplyState.Rejected,
);

const variant = computed((): 'destructive-subtle' | 'secondary' => {
    if (isRejected.value) {
        return 'destructive-subtle';
    }

    return 'secondary';
});

const labelKey = computed((): string => {
    if (isRejected.value) {
        return 'inbox.review.state.rejected';
    }

    return 'inbox.review.state.pending';
});
</script>

<template>
    <Badge
        v-if="isShown"
        :variant="variant"
        :data-state="state"
        data-testid="inbox-review-reply-state"
    >
        {{ $t(labelKey) }}
    </Badge>
</template>
