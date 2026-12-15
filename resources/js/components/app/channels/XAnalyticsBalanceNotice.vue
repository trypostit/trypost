<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { useEventListener } from '@vueuse/core';
import { computed } from 'vue';

import WarningLine from '@/components/app/WarningLine.vue';
import WarningLink from '@/components/app/WarningLink.vue';
import { index as billingIndex } from '@/routes/app/billing';
import type { WalletStatus } from '@/types/app/wallet';

interface BalancePrompt {
    kind: 'top-up' | 'subscribe';
    href: string;
    message: string;
    link: string;
}

const props = defineProps<{ wallet: WalletStatus }>();

const prompt = computed((): BalancePrompt | null => {
    if (props.wallet.can_top_up) {
        return {
            kind: 'top-up',
            href: billingIndex.url({ query: { tab: 'balance' } }),
            message: 'channels.x_analytics.unfunded.owner',
            link: 'channels.x_analytics.unfunded.add_funds',
        };
    }

    if (props.wallet.needs_subscription) {
        return {
            kind: 'subscribe',
            href: billingIndex.url({ query: { tab: 'plan' } }),
            message: 'channels.x_analytics.unfunded.owner_unsubscribed',
            link: 'channels.x_analytics.unfunded.subscribe',
        };
    }

    return null;
});

const warningParams = computed((): Record<string, string> => ({
    balance: props.wallet.balance,
    owner: props.wallet.owner_name,
}));

/** Funds are added in another tab (the link opens billing there), so coming back reads the balance again. */
const reloadBalance = (): void => {
    router.reload({ only: ['xReadsUnfunded', 'walletStatus'] });
};

useEventListener(window, 'focus', reloadBalance);
</script>

<template>
    <WarningLine data-testid="x-analytics-unfunded">
        <template v-if="prompt">
            {{ $t(prompt.message, warningParams) }}
            <WarningLink
                :href="prompt.href"
                :data-testid="`x-analytics-unfunded-${prompt.kind}`"
            >
                {{ $t(prompt.link) }}
            </WarningLink>
        </template>
        <template v-else>
            {{ $t('channels.x_analytics.unfunded.member', warningParams) }}
        </template>
    </WarningLine>
</template>
