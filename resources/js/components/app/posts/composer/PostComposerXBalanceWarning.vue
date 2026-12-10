<script setup lang="ts">
import { IconExternalLink } from '@tabler/icons-vue';
import { computed } from 'vue';

import WarningLine from '@/components/app/WarningLine.vue';
import { formatMicros } from '@/lib/app/micros';
import { index as billingIndex } from '@/routes/app/billing';
import type { WalletStatus } from '@/types/app/wallet';

const props = defineProps<{
    wallet: WalletStatus;
    costMicros: number;
}>();

const warningParams = computed((): Record<string, string> => ({
    cost: formatMicros(props.costMicros),
    balance: formatMicros(props.wallet.balance_micros),
    owner: props.wallet.owner_name,
}));

const balanceUrl = billingIndex.url({ query: { tab: 'balance' } });

const planUrl = billingIndex.url({ query: { tab: 'plan' } });
</script>

<template>
    <WarningLine data-testid="x-balance-warning">
        <template v-if="wallet.can_fund">
            {{ $t('posts.form.x_balance.warning', warningParams) }}
            {{ ' ' }}
            <a
                :href="balanceUrl"
                target="_blank"
                rel="noopener noreferrer"
                class="inline-flex items-center gap-1 font-medium underline underline-offset-2 hover:text-foreground/80"
                data-testid="x-balance-add-funds"
            >
                {{ $t('posts.form.x_balance.add_funds') }}
                <IconExternalLink class="size-3.5 shrink-0" aria-hidden="true" />
            </a>
        </template>
        <template v-else-if="wallet.needs_subscription">
            {{ $t('posts.form.x_balance.warning_unsubscribed', warningParams) }}
            {{ ' ' }}
            <a
                :href="planUrl"
                target="_blank"
                rel="noopener noreferrer"
                class="inline-flex items-center gap-1 font-medium underline underline-offset-2 hover:text-foreground/80"
                data-testid="x-balance-subscribe"
            >
                {{ $t('posts.form.x_balance.subscribe') }}
                <IconExternalLink class="size-3.5 shrink-0" aria-hidden="true" />
            </a>
        </template>
        <template v-else>
            {{ $t('posts.form.x_balance.warning_member', warningParams) }}
        </template>
    </WarningLine>
</template>
