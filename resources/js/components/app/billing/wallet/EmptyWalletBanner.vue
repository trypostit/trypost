<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { IconAlertTriangle } from '@tabler/icons-vue';
import { computed } from 'vue';

import { type WalletPrompt, walletPrompt } from '@/lib/app/walletPrompt';
import { filled } from '@/lib/helpers';
import type { SharedData } from '@/types';
import type { WalletStatus } from '@/types/app/wallet';

const PROMPT_COPY = {
    'top-up': {
        message: 'billing.wallet.banner.owner',
        link: 'billing.wallet.banner.add_funds',
    },
    subscribe: {
        message: 'billing.wallet.banner.owner_unsubscribed',
        link: 'billing.wallet.banner.subscribe',
    },
};

const page = usePage<SharedData>();

const emptyWallet = computed((): WalletStatus | null => {
    const wallet = page.props.walletStatus;

    if (!filled(wallet)) {
        return null;
    }

    if (!wallet.shows_empty_banner) {
        return null;
    }

    return wallet;
});

const prompt = computed((): WalletPrompt | null => {
    if (!filled(emptyWallet.value)) {
        return null;
    }

    return walletPrompt(emptyWallet.value, PROMPT_COPY);
});
</script>

<template>
    <div
        v-if="emptyWallet"
        role="status"
        class="flex shrink-0 flex-wrap items-center justify-center gap-x-2 gap-y-1 bg-warning/15 px-4 py-2 text-sm"
        data-testid="empty-wallet-banner"
    >
        <IconAlertTriangle class="size-4 shrink-0 text-warning" />
        <template v-if="prompt">
            <span>{{ $t(prompt.message) }}</span>
            <Link
                :href="prompt.href"
                class="font-medium underline underline-offset-2 hover:text-foreground/80"
                :data-testid="`empty-wallet-banner-${prompt.kind}`"
            >
                {{ $t(prompt.link) }}
            </Link>
        </template>
        <span v-else>{{
            $t('billing.wallet.banner.member', {
                owner: emptyWallet.owner_name,
            })
        }}</span>
    </div>
</template>
