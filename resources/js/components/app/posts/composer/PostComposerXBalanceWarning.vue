<script setup lang="ts">
import { computed } from 'vue';

import XBalanceWarning from '@/components/app/XBalanceWarning.vue';
import type { WalletStatus } from '@/types/app/wallet';

const props = defineProps<{
    wallet: WalletStatus;
    publishesNow: boolean;
}>();

const messageGroup = computed((): string => {
    if (props.publishesNow) {
        return 'posts.form.x_balance.warning';
    }

    return 'posts.form.x_balance.warning_scheduled';
});
</script>

<template>
    <XBalanceWarning
        :wallet="wallet"
        :message-group="messageGroup"
        link-group="posts.form.x_balance"
        test-id-prefix="x-balance"
        data-testid="x-balance-warning"
    />
</template>
