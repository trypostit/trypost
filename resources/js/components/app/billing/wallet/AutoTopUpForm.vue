<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed } from 'vue';

import WarningLine from '@/components/app/WarningLine.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { filled, transform } from '@/lib/helpers';
import { update } from '@/routes/app/billing/wallet/auto-top-up';
import type { WalletAutoTopUp } from '@/types/app/wallet';

const props = defineProps<{
    autoTopUp: WalletAutoTopUp;
    hasCard: boolean;
}>();

const dollarsField = (dollars: number | null): string => transform(dollars, String, '');

const form = useForm({
    enabled: props.autoTopUp.enabled,
    threshold: dollarsField(props.autoTopUp.threshold),
    amount: dollarsField(props.autoTopUp.amount),
    monthly_limit: dollarsField(props.autoTopUp.monthly_limit),
});

const canTurnOn = computed((): boolean => {
    if (props.hasCard) {
        return true;
    }

    return form.enabled;
});

type Translate = (key: string, replacements?: Record<string, string>) => string;

const ruleText = (translate: Translate): string | null => {
    const { enabled, threshold_formatted, amount_formatted, monthly_limit_formatted } = props.autoTopUp;

    if (!enabled) {
        return null;
    }

    if (!filled(threshold_formatted)) {
        return null;
    }

    if (!filled(amount_formatted)) {
        return null;
    }

    const rule = translate('billing.wallet.auto_top_up.rule', {
        threshold: threshold_formatted,
        amount: amount_formatted,
    });

    if (!filled(monthly_limit_formatted)) {
        return rule;
    }

    const limit = translate('billing.wallet.auto_top_up.rule_limit', {
        limit: monthly_limit_formatted,
    });

    return `${rule} ${limit}`;
};

const toggle = (enabled: boolean): void => {
    form.enabled = enabled;
};

const save = (): void => {
    form.put(update.url(), { preserveScroll: true });
};
</script>

<template>
    <form class="flex flex-col gap-5" @submit.prevent="save">
        <WarningLine
            v-if="autoTopUp.failed"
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

        <div class="flex items-center justify-between gap-4">
            <Label for="wallet-auto-top-up-enabled" class="font-emphasis">
                {{ $t('billing.wallet.auto_top_up.enabled') }}
            </Label>
            <Switch
                id="wallet-auto-top-up-enabled"
                :model-value="form.enabled"
                :disabled="!canTurnOn"
                class="shrink-0"
                data-testid="wallet-auto-top-up-enabled"
                @update:model-value="toggle"
            />
        </div>
        <InputError :message="form.errors.enabled" />

        <div v-if="form.enabled" class="grid gap-4 sm:grid-cols-3">
            <div class="grid content-start gap-2 sm:row-span-3 sm:grid-rows-subgrid">
                <Label for="wallet-auto-top-up-threshold">
                    {{ $t('billing.wallet.auto_top_up.threshold') }}
                </Label>
                <Input
                    id="wallet-auto-top-up-threshold"
                    v-model="form.threshold"
                    type="number"
                    inputmode="numeric"
                    data-testid="wallet-auto-top-up-threshold"
                />
                <InputError :message="form.errors.threshold" />
            </div>
            <div class="grid content-start gap-2 sm:row-span-3 sm:grid-rows-subgrid">
                <Label for="wallet-auto-top-up-amount">
                    {{ $t('billing.wallet.auto_top_up.amount') }}
                </Label>
                <Input
                    id="wallet-auto-top-up-amount"
                    v-model="form.amount"
                    type="number"
                    inputmode="numeric"
                    data-testid="wallet-auto-top-up-amount"
                />
                <InputError :message="form.errors.amount" />
            </div>
            <div class="grid content-start gap-2 sm:row-span-3 sm:grid-rows-subgrid">
                <Label for="wallet-auto-top-up-monthly-limit">
                    {{ $t('billing.wallet.auto_top_up.monthly_limit') }}
                </Label>
                <Input
                    id="wallet-auto-top-up-monthly-limit"
                    v-model="form.monthly_limit"
                    type="number"
                    inputmode="numeric"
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

        <div class="flex flex-wrap items-center justify-between gap-4">
            <p
                v-if="ruleText($t)"
                class="text-sm text-muted-foreground"
                data-testid="wallet-auto-top-up-rule"
            >
                {{ ruleText($t) }}
            </p>
            <Button
                type="submit"
                variant="outline"
                class="ms-auto"
                :loading="form.processing"
                data-testid="wallet-auto-top-up-save"
            >
                {{ $t('billing.wallet.auto_top_up.save') }}
            </Button>
        </div>
    </form>
</template>
