<script setup lang="ts">
import { computed } from 'vue';

import WarningLine from '@/components/app/WarningLine.vue';
import WarningLink from '@/components/app/WarningLink.vue';
import { filled } from '@/lib/helpers';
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
    messageGroup: string;
    linkGroup?: string;
    testIdPrefix: string;
}>();

const linkKeyGroup = computed((): string => {
    if (filled(props.linkGroup)) {
        return props.linkGroup;
    }

    return props.messageGroup;
});

const prompt = computed((): BalancePrompt | null => {
    if (props.wallet.can_top_up) {
        return {
            kind: 'top-up',
            href: billingIndex.url({ query: { tab: 'balance' } }),
            message: `${props.messageGroup}.owner`,
            link: `${linkKeyGroup.value}.add_funds`,
        };
    }

    if (props.wallet.needs_subscription) {
        return {
            kind: 'subscribe',
            href: billingIndex.url({ query: { tab: 'plan' } }),
            message: `${props.messageGroup}.owner_unsubscribed`,
            link: `${linkKeyGroup.value}.subscribe`,
        };
    }

    return null;
});

const memberMessage = computed((): string => `${props.messageGroup}.member`);

const warningParams = computed((): Record<string, string> => ({
    balance: props.wallet.balance,
    owner: props.wallet.owner_name,
}));
</script>

<template>
    <WarningLine>
        <template v-if="prompt">
            {{ $t(prompt.message, warningParams) }}
            <WarningLink
                :href="prompt.href"
                :data-testid="`${testIdPrefix}-${prompt.kind}`"
            >
                {{ $t(prompt.link) }}
            </WarningLink>
        </template>
        <template v-else>
            {{ $t(memberMessage, warningParams) }}
        </template>
    </WarningLine>
</template>
