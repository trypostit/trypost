<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { IconExternalLink } from '@tabler/icons-vue';
import { computed } from 'vue';

import WarningLine from '@/components/app/WarningLine.vue';
import { formatMicros } from '@/lib/app/micros';
import { type WalletPrompt, walletPrompt } from '@/lib/app/walletPrompt';
import { filled } from '@/lib/helpers';
import type { SharedData } from '@/types';
import type { WalletStatus } from '@/types/app/wallet';

const PROMPT_COPY = {
    'top-up': {
        message: 'posts.form.x_balance.warning.owner',
        link: 'posts.form.x_balance.add_funds',
    },
    subscribe: {
        message: 'posts.form.x_balance.warning.owner_unsubscribed',
        link: 'posts.form.x_balance.subscribe',
    },
};

const props = defineProps<{
    costMicros: number;
}>();

const page = usePage<SharedData>();

const wallet = computed(
    (): WalletStatus | null => page.props.walletStatus ?? null,
);

const prompt = computed((): WalletPrompt | null => {
    if (!filled(wallet.value)) {
        return null;
    }

    return walletPrompt(wallet.value, PROMPT_COPY);
});

const warningParams = (current: WalletStatus): Record<string, string> => ({
    cost: formatMicros(props.costMicros),
    balance: formatMicros(current.balance_micros),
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
