<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { useEventListener } from '@vueuse/core';

import XBalanceWarning from '@/components/app/XBalanceWarning.vue';
import type { WalletStatus } from '@/types/app/wallet';

const props = defineProps<{
    wallet: WalletStatus;
    copyGroup: string;
    testIdPrefix: string;
    unfundedProp: string;
}>();

/** Funds are added in another tab (the link opens billing there), so coming back reads the balance again. */
const reloadBalance = (): void => {
    router.reload({ only: [props.unfundedProp, 'walletStatus'] });
};

useEventListener(window, 'focus', reloadBalance);
</script>

<template>
    <XBalanceWarning
        :wallet="wallet"
        :message-group="copyGroup"
        :link-group="copyGroup"
        :test-id-prefix="testIdPrefix"
        :data-testid="testIdPrefix"
    />
</template>
