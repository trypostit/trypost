<script setup lang="ts">
import { computed } from 'vue';

import { Badge, type BadgeVariant } from '@/components/ui/badge';
import { subscriptionState } from '@/lib/admin/subscriptions';
import { filled } from '@/lib/helpers';
import type { AdminSubscription } from '@/types/admin/billing';

const props = defineProps<{
    subscription: AdminSubscription;
}>();

const state = computed((): { label: string; variant: BadgeVariant } => {
    if (filled(props.subscription.state)) {
        return subscriptionState(props.subscription.state);
    }

    return subscriptionState(props.subscription.stripe_status);
});
</script>

<template>
    <Badge :variant="state.variant">{{ state.label }}</Badge>
</template>
