<script setup lang="ts">
import { useForm, useHttp } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { activeLocale } from '@/language';
import { formatMicros, MICROS_PER_DOLLAR } from '@/lib/app/micros';
import { reaisCentsFor } from '@/lib/app/topUpCharge';
import { blank, filled } from '@/lib/helpers';
import { store } from '@/routes/app/billing/wallet/top-up';
import { show as showQuote } from '@/routes/app/billing/wallet/top-up/quote';
import type { Wallet, WalletTopUpQuote } from '@/types/app/wallet';

const props = defineProps<{
    topUp: Wallet['top_up'];
}>();

const open = defineModel<boolean>('open', { default: false });

const form = useForm<{ amount: number | string }>({
    amount: props.topUp.presets[0],
});

const formatDollars = (dollars: number): string =>
    formatMicros(dollars * MICROS_PER_DOLLAR);

const minAmount = computed((): string => formatDollars(props.topUp.min));
const maxAmount = computed((): string => formatDollars(props.topUp.max));

const isPicked = (preset: number): boolean => form.amount === preset;

const pickPreset = (preset: number): void => {
    form.amount = preset;
};

const formatReais = (cents: number): string =>
    new Intl.NumberFormat(activeLocale.value, { style: 'currency', currency: 'BRL' }).format(cents / 100);

const hasAmount = computed((): boolean => filled(form.amount));

const quoteHttp = useHttp<Record<string, never>, WalletTopUpQuote>({});

const quote = ref<WalletTopUpQuote | null>(null);

const loadQuote = async (): Promise<void> => {
    quote.value = null;

    const response = await quoteHttp.get(showQuote.url()).catch(() => null);

    if (filled(response)) {
        quote.value = response;
    }
};

const quoteLoaded = computed((): boolean => filled(quote.value));

const reaisToPay = computed((): string => {
    const rate = quote.value?.rate;

    if (blank(form.amount)) {
        return '';
    }

    if (filled(rate)) {
        return formatReais(reaisCentsFor(Number(form.amount), rate));
    }

    return '';
});

const reaisUnavailable = computed((): boolean => {
    if (quote.value?.currency !== 'brl') {
        return false;
    }

    return blank(quote.value.rate);
});

const submitDisabled = computed((): boolean => {
    if (!hasAmount.value) {
        return true;
    }

    return reaisUnavailable.value;
});

const submitLabel = (translate: (key: string, replacements?: Record<string, string>) => string): string => {
    if (blank(form.amount)) {
        return translate('billing.wallet.add_funds.button');
    }

    return translate('billing.wallet.add_funds.submit', {
        amount: formatDollars(Number(form.amount)),
    });
};

const closeDialog = (): void => {
    open.value = false;
};

watch(open, (isOpen) => {
    if (isOpen) {
        form.reset();
        form.clearErrors();
        loadQuote();
    }
});

const submit = (): void => {
    form.post(store.url());
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            data-testid="wallet-add-funds-dialog"
            :data-quote-loaded="quoteLoaded"
            class="gap-0 p-0 sm:max-w-md"
        >
            <form @submit.prevent="submit">
                <div class="flex flex-col gap-1.5 px-8 pt-7 pb-5">
                    <DialogTitle class="font-sans text-base font-emphasis">
                        {{ $t('billing.wallet.add_funds.button') }}
                    </DialogTitle>
                    <DialogDescription class="text-sm text-muted-foreground">
                        {{
                            $t('billing.wallet.add_funds.description', {
                                min: minAmount,
                                max: maxAmount,
                            })
                        }}
                    </DialogDescription>
                </div>

                <div class="flex flex-col gap-5 px-8 pb-6">
                    <div class="grid grid-cols-4 gap-2">
                        <Button
                            v-for="preset in topUp.presets"
                            :key="preset"
                            type="button"
                            variant="outline"
                            class="tabular-nums aria-pressed:border-primary aria-pressed:bg-primary/10"
                            :aria-pressed="isPicked(preset)"
                            :data-testid="`wallet-preset-${preset}`"
                            @click="pickPreset(preset)"
                        >
                            {{ formatDollars(preset) }}
                        </Button>
                    </div>

                    <div class="grid gap-2">
                        <Label for="wallet-add-funds-amount">
                            {{ $t('billing.wallet.add_funds.custom') }}
                        </Label>
                        <Input
                            id="wallet-add-funds-amount"
                            v-model.number="form.amount"
                            type="number"
                            inputmode="numeric"
                            data-testid="wallet-add-funds-amount"
                        />
                        <p
                            v-if="filled(reaisToPay)"
                            class="text-sm text-muted-foreground tabular-nums"
                            data-testid="wallet-add-funds-charge"
                        >
                            {{ $t('billing.wallet.add_funds.charge_in_reais', { amount: reaisToPay }) }}
                        </p>
                        <p
                            v-if="reaisUnavailable"
                            class="text-sm text-muted-foreground"
                            data-testid="wallet-add-funds-charge-unavailable"
                        >
                            {{ $t('billing.wallet.add_funds.rate_unavailable') }}
                        </p>
                        <InputError :message="form.errors.amount" />
                    </div>
                </div>

                <DialogFooter class="mx-2 mb-2">
                    <Button
                        variant="ghost"
                        type="button"
                        data-testid="wallet-add-funds-cancel"
                        @click="closeDialog"
                    >
                        {{ $t('common.cancel') }}
                    </Button>
                    <Button
                        type="submit"
                        :loading="form.processing"
                        :disabled="submitDisabled"
                        data-testid="wallet-add-funds-submit"
                    >
                        {{ submitLabel($t) }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
