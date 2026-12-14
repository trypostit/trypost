<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';

import DollarAmountInput from '@/components/DollarAmountInput.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import { filled, transform } from '@/lib/helpers';
import { currency } from '@/lib/money';
import { store } from '@/routes/app/billing/wallet/top-up';
import type { WalletTopUp } from '@/types/app/wallet';

type Translate = (key: string, replacements?: Record<string, string>) => string;

const props = defineProps<{
    topUp: WalletTopUp;
}>();

const open = defineModel<boolean>('open', { default: false });

const form = useForm({
    amount: transform(props.topUp.preset_dollars[0], String, ''),
});

const minAmount = computed((): string => currency(props.topUp.min_dollars));
const maxAmount = computed((): string => currency(props.topUp.max_dollars));

const isPresetPicked = (preset: number): boolean => form.amount === String(preset);

const pickPreset = (preset: number): void => {
    form.amount = String(preset);
};

const hasAmount = computed((): boolean => filled(form.amount));

const submitLabel = (translate: Translate): string => {
    if (!hasAmount.value) {
        return translate('billing.wallet.add_funds.button');
    }

    return translate('billing.wallet.add_funds.submit', {
        amount: currency(Number(form.amount)),
    });
};

const closeDialog = (): void => {
    open.value = false;
};

watch(open, (isOpen) => {
    if (isOpen) {
        form.reset();
        form.clearErrors();
    }
});

const submit = (): void => {
    form.post(store.url());
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            data-testid="wallet-top-up-dialog"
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
                            v-for="preset in topUp.preset_dollars"
                            :key="preset"
                            type="button"
                            variant="outline"
                            class="tabular-nums aria-pressed:border-primary aria-pressed:bg-primary/10"
                            :aria-pressed="isPresetPicked(preset)"
                            :data-testid="`wallet-preset-${preset}`"
                            @click="pickPreset(preset)"
                        >
                            {{ currency(preset) }}
                        </Button>
                    </div>

                    <div class="grid gap-2">
                        <Label for="wallet-top-up-amount">
                            {{ $t('billing.wallet.add_funds.custom') }}
                        </Label>
                        <DollarAmountInput
                            id="wallet-top-up-amount"
                            v-model="form.amount"
                            data-testid="wallet-top-up-amount"
                        />
                        <InputError :message="form.errors.amount" />
                    </div>
                </div>

                <DialogFooter class="mx-2 mb-2">
                    <Button
                        variant="ghost"
                        type="button"
                        data-testid="wallet-top-up-cancel"
                        @click="closeDialog"
                    >
                        {{ $t('common.cancel') }}
                    </Button>
                    <Button
                        type="submit"
                        :loading="form.processing"
                        :disabled="!hasAmount"
                        data-testid="wallet-top-up-submit"
                    >
                        {{ submitLabel($t) }}
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
