<script setup lang="ts">
import { ref } from 'vue';

import AddFundsDialog from '@/components/app/billing/wallet/AddFundsDialog.vue';
import { Button } from '@/components/ui/button';
import type { Wallet } from '@/types/app/wallet';

defineProps<{
    wallet: Wallet;
    subscribing: boolean;
}>();

const emit = defineEmits<{
    subscribe: [];
}>();

const isAddFundsOpen = ref(false);

const openAddFunds = (): void => {
    isAddFundsOpen.value = true;
};

const subscribe = (): void => {
    emit('subscribe');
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
            <p
                v-if="!wallet.can_fund"
                class="text-sm text-foreground"
                data-testid="wallet-subscription-required"
            >
                {{ $t('billing.wallet.subscription_required') }}
            </p>
        </div>
        <template v-if="wallet.can_fund">
            <Button
                class="shrink-0"
                data-testid="wallet-add-funds"
                @click="openAddFunds"
            >
                {{ $t('billing.wallet.add_funds.button') }}
            </Button>

            <AddFundsDialog
                v-model:open="isAddFundsOpen"
                :top-up="wallet.top_up"
            />
        </template>
        <Button
            v-else
            class="shrink-0"
            :loading="subscribing"
            data-testid="wallet-subscribe"
            @click="subscribe"
        >
            {{ $t('billing.wallet.subscribe') }}
        </Button>
    </div>
</template>
