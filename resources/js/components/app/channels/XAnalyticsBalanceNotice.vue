<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { useEventListener } from '@vueuse/core';

import XBalanceWarning from '@/components/app/XBalanceWarning.vue';
import type { WalletStatus } from '@/types/app/wallet';

defineProps<{ wallet: WalletStatus }>();

/** Funds are added in another tab (the link opens billing there), so coming back reads the balance again. */
const reloadBalance = (): void => {
    router.reload({ only: ['xReadsUnfunded', 'walletStatus'] });
};

useEventListener(window, 'focus', reloadBalance);
</script>

<template>
    <XBalanceWarning
        :wallet="wallet"
        message-group="channels.x_analytics.unfunded"
        link-group="channels.x_analytics.unfunded"
        test-id-prefix="x-analytics-unfunded"
        data-testid="x-analytics-unfunded"
    />
</template>
