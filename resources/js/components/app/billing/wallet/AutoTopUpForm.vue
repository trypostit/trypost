<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

import WarningLine from '@/components/app/WarningLine.vue';
import DollarAmountInput from '@/components/DollarAmountInput.vue';
import InputError from '@/components/InputError.vue';
import SettingsSection from '@/components/settings/SettingsSection.vue';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { transform } from '@/lib/helpers';
import { update } from '@/routes/app/billing/wallet/auto-top-up';
import type { WalletAutoTopUp } from '@/types/app/wallet';

const props = defineProps<{
    autoTopUp: WalletAutoTopUp;
    hasCard: boolean;
}>();

const dollarsField = (dollars: number | null): string => transform(dollars, String, '');

const form = useForm({
    enabled: props.autoTopUp.enabled,
    threshold: dollarsField(props.autoTopUp.threshold_dollars),
    amount: dollarsField(props.autoTopUp.amount_dollars),
    monthly_limit: dollarsField(props.autoTopUp.monthly_limit_dollars),
});

const canToggleAutoTopUp = computed((): boolean => {
    if (props.hasCard) {
        return true;
    }

    return form.enabled;
});

const save = (): void => {
    form.put(update.url(), { preserveScroll: true });
};
</script>

<template>
    <SettingsSection :title="$t('billing.wallet.auto_top_up.title')">
        <form
            class="overflow-hidden rounded-xl border border-border bg-card"
            data-testid="wallet-auto-top-up-form"
            @submit.prevent="save"
        >
            <div class="flex flex-col gap-4 p-5 sm:p-6">
                <div class="flex items-start justify-between gap-4">
                    <div class="flex min-w-0 flex-col gap-1">
                        <Label
                            for="wallet-auto-top-up-enabled"
                            class="font-emphasis"
                        >
                            {{ $t('billing.wallet.auto_top_up.enabled') }}
                        </Label>
                        <p class="text-sm text-muted-foreground">
                            {{ $t('billing.wallet.auto_top_up.description') }}
                        </p>
                    </div>
                    <Switch
                        id="wallet-auto-top-up-enabled"
                        v-model="form.enabled"
                        :disabled="!canToggleAutoTopUp"
                        class="shrink-0"
                        data-testid="wallet-auto-top-up-enabled"
                    />
                </div>
                <InputError :message="form.errors.enabled" />

                <WarningLine
                    v-if="autoTopUp.has_failed"
                    data-testid="wallet-auto-top-up-failed"
                >
                    {{ $t('billing.wallet.auto_top_up.failed') }}
                </WarningLine>
                <p
                    v-else-if="!hasCard"
                    class="text-sm text-muted-foreground"
                    data-testid="wallet-auto-top-up-needs-card"
                >
                    {{ $t('billing.wallet.auto_top_up.needs_card') }}
                </p>
            </div>

            <div
                v-if="form.enabled"
                class="grid gap-4 border-t border-border p-5 sm:grid-cols-3 sm:p-6"
            >
                <div class="grid content-start gap-2 sm:row-span-3 sm:grid-rows-subgrid">
                    <Label for="wallet-auto-top-up-threshold" class="leading-snug">
                        {{ $t('billing.wallet.auto_top_up.threshold') }}
                    </Label>
                    <DollarAmountInput
                        id="wallet-auto-top-up-threshold"
                        v-model="form.threshold"
                        data-testid="wallet-auto-top-up-threshold"
                    />
                    <InputError :message="form.errors.threshold" />
                </div>
                <div class="grid content-start gap-2 sm:row-span-3 sm:grid-rows-subgrid">
                    <Label for="wallet-auto-top-up-amount" class="leading-snug">
                        {{ $t('billing.wallet.auto_top_up.amount') }}
                    </Label>
                    <DollarAmountInput
                        id="wallet-auto-top-up-amount"
                        v-model="form.amount"
                        data-testid="wallet-auto-top-up-amount"
                    />
                    <InputError :message="form.errors.amount" />
                </div>
                <div class="grid content-start gap-2 sm:row-span-3 sm:grid-rows-subgrid">
                    <Label for="wallet-auto-top-up-monthly-limit" class="leading-snug">
                        {{ $t('billing.wallet.auto_top_up.monthly_limit') }}
                    </Label>
                    <DollarAmountInput
                        id="wallet-auto-top-up-monthly-limit"
                        v-model="form.monthly_limit"
                        aria-describedby="wallet-auto-top-up-monthly-limit-help"
                        data-testid="wallet-auto-top-up-monthly-limit"
                    />
                    <div class="grid content-start gap-2">
                        <p
                            id="wallet-auto-top-up-monthly-limit-help"
                            class="text-sm text-muted-foreground"
                        >
                            {{ $t('billing.wallet.auto_top_up.monthly_limit_help') }}
                        </p>
                        <InputError :message="form.errors.monthly_limit" />
                    </div>
                </div>
            </div>

            <div
                class="flex justify-end border-t border-border bg-muted/40 px-5 py-3 sm:px-6"
            >
                <Button
                    type="submit"
                    :loading="form.processing"
                    data-testid="wallet-auto-top-up-save"
                >
                    {{ $t('billing.wallet.auto_top_up.save') }}
                </Button>
            </div>
        </form>
    </SettingsSection>
</template>
