<script setup lang="ts">
import { ref } from 'vue';

import AddFundsDialog from '@/components/app/billing/wallet/AddFundsDialog.vue';
import { Button } from '@/components/ui/button';
import type { Wallet } from '@/types/app/wallet';

defineProps<{
    wallet: Wallet;
}>();

const isAddFundsOpen = ref(false);

const openAddFunds = (): void => {
    isAddFundsOpen.value = true;
};
</script>

<template>
    <div
        class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-border bg-card p-5 sm:p-6"
    >
        <div class="flex min-w-0 flex-col gap-2">
            <p class="text-sm text-muted-foreground">
                {{ $t('billing.wallet.balance.title') }}
            </p>
            <p
                class="text-3xl leading-none font-emphasis tracking-tight text-foreground tabular-nums"
                data-testid="wallet-balance"
            >
                {{ wallet.balance }}
            </p>
            <p class="text-sm text-muted-foreground">
                {{ $t('billing.wallet.balance.description') }}
            </p>
        </div>
        <Button
            class="shrink-0"
            data-testid="wallet-add-funds"
            @click="openAddFunds"
        >
            {{ $t('billing.wallet.add_funds.button') }}
        </Button>

        <AddFundsDialog v-model:open="isAddFundsOpen" :top-up="wallet.top_up" />
    </div>
</template>
