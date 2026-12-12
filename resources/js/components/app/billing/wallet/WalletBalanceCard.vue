<script setup lang="ts">
import { IconInfoCircle, IconRepeat } from '@tabler/icons-vue';
import { ref } from 'vue';

import WalletTopUpDialog from '@/components/app/billing/wallet/WalletTopUpDialog.vue';
import SettingsSection from '@/components/settings/SettingsSection.vue';
import { Button } from '@/components/ui/button';
import { formatDollars } from '@/lib/app/micros';
import { filled } from '@/lib/helpers';
import type { Wallet } from '@/types/app/wallet';

const props = defineProps<{
    wallet: Wallet;
    isSubscribing: boolean;
}>();

const emit = defineEmits<{
    subscribe: [];
}>();

type Translate = (key: string, replacements?: Record<string, string>) => string;

const isTopUpDialogOpen = ref(false);

const openTopUpDialog = (): void => {
    isTopUpDialogOpen.value = true;
};

const subscribe = (): void => {
    emit('subscribe');
};

const autoTopUpStatus = (translate: Translate): string => {
    const {
        enabled,
        threshold_dollars: threshold,
        amount_dollars: amount,
        monthly_limit_dollars: monthlyLimit,
    } = props.wallet.auto_top_up;

    if (!enabled) {
        return translate('billing.wallet.auto_top_up.off');
    }

    if (!filled(threshold)) {
        return translate('billing.wallet.auto_top_up.off');
    }

    if (!filled(amount)) {
        return translate('billing.wallet.auto_top_up.off');
    }

    const rule = translate('billing.wallet.auto_top_up.rule', {
        threshold: formatDollars(threshold),
        amount: formatDollars(amount),
    });

    if (!filled(monthlyLimit)) {
        return rule;
    }

    const limit = translate('billing.wallet.auto_top_up.rule_limit', {
        limit: formatDollars(monthlyLimit),
    });

    return `${rule} ${limit}`;
};
</script>

<template>
    <SettingsSection
        :title="$t('billing.wallet.balance.title')"
        :description="$t('billing.wallet.balance.description')"
    >
        <div class="overflow-hidden rounded-xl border border-border bg-card">
            <div
                class="flex flex-wrap items-center justify-between gap-4 p-5 sm:p-6"
            >
                <p
                    class="text-3xl leading-none font-emphasis tracking-tight text-foreground tabular-nums"
                    data-testid="wallet-balance"
                >
                    {{ wallet.balance }}
                </p>
                <template v-if="wallet.can_top_up">
                    <Button
                        class="shrink-0"
                        data-testid="wallet-top-up"
                        @click="openTopUpDialog"
                    >
                        {{ $t('billing.wallet.add_funds.button') }}
                    </Button>

                    <WalletTopUpDialog
                        v-model:open="isTopUpDialogOpen"
                        :top-up="wallet.top_up"
                    />
                </template>
                <Button
                    v-else
                    class="shrink-0"
                    :loading="isSubscribing"
                    data-testid="wallet-subscribe"
                    @click="subscribe"
                >
                    {{ $t('billing.wallet.subscribe') }}
                </Button>
            </div>
            <p
                v-if="wallet.can_top_up"
                class="flex items-start gap-1.5 border-t border-border bg-muted/40 px-5 py-3 text-sm text-muted-foreground sm:px-6"
                data-testid="wallet-auto-top-up-rule"
            >
                <IconRepeat class="mt-0.5 size-4 shrink-0" />
                {{ autoTopUpStatus($t) }}
            </p>
            <p
                v-else
                class="flex items-start gap-1.5 border-t border-border bg-muted/40 px-5 py-3 text-sm text-muted-foreground sm:px-6"
                data-testid="wallet-subscription-required"
            >
                <IconInfoCircle class="mt-0.5 size-4 shrink-0" />
                {{ $t('billing.wallet.subscription_required') }}
            </p>
        </div>
    </SettingsSection>
</template>
