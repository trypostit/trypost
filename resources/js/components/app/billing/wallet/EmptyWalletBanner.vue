<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { IconAlertTriangle } from '@tabler/icons-vue';
import { computed } from 'vue';

import { billingBalanceTabUrl, billingPlanTabUrl } from '@/lib/app/billingLinks';
import { filled } from '@/lib/helpers';
import type { SharedData } from '@/types';
import type { WalletStatus } from '@/types/app/wallet';

const BILLING_PAGE = 'app/settings/account/Billing';

const page = usePage<SharedData>();

const emptyWallet = computed((): WalletStatus | null => {
    const wallet = page.props.walletStatus;

    if (!filled(wallet)) {
        return null;
    }

    if (!wallet.has_x_channel) {
        return null;
    }

    if (page.component === BILLING_PAGE) {
        return null;
    }

    const prices = page.props.xPublishPrices;

    if (!filled(prices)) {
        return null;
    }

    if (wallet.balance_micros >= prices.post_create_micros) {
        return null;
    }

    return wallet;
});

const balanceUrl = billingBalanceTabUrl();

const planUrl = billingPlanTabUrl();
</script>

<template>
    <div
        v-if="emptyWallet"
        role="status"
        class="flex shrink-0 flex-wrap items-center justify-center gap-x-2 gap-y-1 bg-warning/15 px-4 py-2 text-sm"
        data-testid="empty-wallet-banner"
    >
        <IconAlertTriangle class="size-4 shrink-0 text-warning" />
        <template v-if="emptyWallet.can_top_up">
            <span>{{ $t('billing.wallet.banner.owner') }}</span>
            <Link
                :href="balanceUrl"
                class="font-medium underline underline-offset-2 hover:text-foreground/80"
                data-testid="empty-wallet-banner-top-up"
            >
                {{ $t('billing.wallet.banner.add_funds') }}
            </Link>
        </template>
        <template v-else-if="emptyWallet.needs_subscription">
            <span>{{ $t('billing.wallet.banner.owner_unsubscribed') }}</span>
            <Link
                :href="planUrl"
                class="font-medium underline underline-offset-2 hover:text-foreground/80"
                data-testid="empty-wallet-banner-subscribe"
            >
                {{ $t('billing.wallet.banner.subscribe') }}
            </Link>
        </template>
        <span v-else>{{
            $t('billing.wallet.banner.member', {
                owner: emptyWallet.owner_name,
            })
        }}</span>
    </div>
</template>
