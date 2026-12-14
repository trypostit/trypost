<script setup lang="ts">
import { IconExternalLink } from '@tabler/icons-vue';
import { computed } from 'vue';

import WarningLine from '@/components/app/WarningLine.vue';
import { index as billingIndex } from '@/routes/app/billing';
import type { WalletStatus } from '@/types/app/wallet';

interface BalancePrompt {
    kind: 'top-up' | 'subscribe';
    href: string;
    message: string;
    link: string;
}

const props = defineProps<{
    wallet: WalletStatus | null;
}>();

const prompt = computed((): BalancePrompt | null => {
    if (props.wallet?.can_top_up) {
        return {
            kind: 'top-up',
            href: billingIndex.url({ query: { tab: 'balance' } }),
            message: 'posts.form.x_balance.warning.owner',
            link: 'posts.form.x_balance.add_funds',
        };
    }

    if (props.wallet?.needs_subscription) {
        return {
            kind: 'subscribe',
            href: billingIndex.url({ query: { tab: 'plan' } }),
            message: 'posts.form.x_balance.warning.owner_unsubscribed',
            link: 'posts.form.x_balance.subscribe',
        };
    }

    return null;
});

const warningParams = (current: WalletStatus): Record<string, string> => ({
    balance: current.balance,
    owner: current.owner_name,
});
</script>

<template>
    <WarningLine v-if="wallet" data-testid="x-balance-warning">
        <template v-if="prompt">
            {{ $t(prompt.message, warningParams(wallet)) }}
            <a
                :href="prompt.href"
                target="_blank"
                rel="noopener noreferrer"
                class="inline-flex items-center gap-1 font-medium underline underline-offset-2 hover:text-foreground/80"
                :data-testid="`x-balance-${prompt.kind}`"
            >
                {{ $t(prompt.link) }}
                <IconExternalLink
                    class="size-3.5 shrink-0"
                    aria-hidden="true"
                />
            </a>
        </template>
        <template v-else>
            {{
                $t('posts.form.x_balance.warning.member', warningParams(wallet))
            }}
        </template>
    </WarningLine>
</template>
