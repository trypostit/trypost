<script setup lang="ts">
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

const prompt = computed((): BalancePrompt | null => {
    if (props.wallet.can_top_up) {
        return {
            kind: 'top-up',
            href: billingIndex.url({ query: { tab: 'balance' } }),
            message: `${messageGroup.value}.owner`,
            link: 'posts.form.x_balance.add_funds',
        };
    }

    if (props.wallet.needs_subscription) {
        return {
            kind: 'subscribe',
            href: billingIndex.url({ query: { tab: 'plan' } }),
            message: `${messageGroup.value}.owner_unsubscribed`,
            link: 'posts.form.x_balance.subscribe',
        };
    }

    return null;
});

const memberMessage = computed((): string => `${messageGroup.value}.member`);

const warningParams = computed((): Record<string, string> => ({
    balance: props.wallet.balance,
    owner: props.wallet.owner_name,
}));
</script>

<template>
    <WarningLine data-testid="x-balance-warning">
        <template v-if="prompt">
            {{ $t(prompt.message, warningParams) }}
            <WarningLink
                :href="prompt.href"
                :data-testid="`x-balance-${prompt.kind}`"
            >
                {{ $t(prompt.link) }}
            </WarningLink>
        </template>
        <template v-else>
            {{ $t(memberMessage, warningParams) }}
        </template>
    </WarningLine>
</template>
