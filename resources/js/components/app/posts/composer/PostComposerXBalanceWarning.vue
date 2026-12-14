<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { IconExternalLink } from '@tabler/icons-vue';
import { computed } from 'vue';

import WarningLine from '@/components/app/WarningLine.vue';
import { currencyFromMicros } from '@/lib/money';
import { index as billingIndex } from '@/routes/app/billing';
import type { SharedData } from '@/types';
import type { WalletStatus } from '@/types/app/wallet';

interface BalancePrompt {
    kind: 'top-up' | 'subscribe';
    href: string;
    message: string;
    link: string;
}

const page = usePage<SharedData>();

const wallet = computed(
    (): WalletStatus | null => page.props.walletStatus ?? null,
);

const prompt = computed((): BalancePrompt | null => {
    if (wallet.value?.can_top_up) {
        return {
            kind: 'top-up',
            href: billingIndex.url({ query: { tab: 'balance' } }),
            message: 'posts.form.x_balance.warning.owner',
            link: 'posts.form.x_balance.add_funds',
        };
    }

    if (wallet.value?.needs_subscription) {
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
    balance: currencyFromMicros(current.balance_micros),
    owner: current.owner_name,
});
</script>

<template>
    <WarningLine v-if="wallet" data-testid="x-balance-warning">
        <template v-if="prompt">
            {{ $t(prompt.message, warningParams(wallet)) }}
            {{ ' ' }}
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
