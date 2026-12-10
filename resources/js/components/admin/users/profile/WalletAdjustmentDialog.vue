<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';

import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogTitle } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group';
import { Textarea } from '@/components/ui/textarea';
import { uuid } from '@/lib/uuid';
import { store as adjustmentStore } from '@/routes/admin/users/wallet/adjustments';

const props = defineProps<{
    userId: string;
    userName: string;
}>();

const open = defineModel<boolean>('open', { default: false });

const form = useForm({ idempotency_key: uuid(), amount: '', direction: 'credit', reason: '' });

watch(open, (isOpen) => {
    if (isOpen) {
        return;
    }

    form.reset();
    form.clearErrors();
    form.idempotency_key = uuid();
});

const closeDialog = (): void => {
    open.value = false;
};

const submit = (): void => {
    form.post(adjustmentStore.url(props.userId), {
        only: ['billing'],
        preserveScroll: true,
        preserveState: true,
        onSuccess: closeDialog,
    });
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent data-testid="wallet-adjustment-dialog" class="gap-0 p-0 sm:max-w-lg">
            <form @submit.prevent="submit">
                <div class="flex flex-col gap-1.5 px-8 pt-7 pb-5">
                    <DialogTitle class="font-sans text-base font-emphasis">Adjust the wallet of {{ userName }}</DialogTitle>
                    <DialogDescription class="text-sm text-muted-foreground">
                        This changes their balance at once, may leave it negative, and stays in the ledger and the admin
                        activity log with your name and the reason.
                    </DialogDescription>
                </div>

                <div class="flex flex-col gap-5 px-8 pb-6">
                    <RadioGroup v-model="form.direction" class="flex gap-6" data-testid="wallet-adjustment-direction">
                        <Label class="flex items-center gap-2 font-normal">
                            <RadioGroupItem value="credit" data-testid="wallet-adjustment-credit" />
                            Credit
                        </Label>
                        <Label class="flex items-center gap-2 font-normal">
                            <RadioGroupItem value="debit" data-testid="wallet-adjustment-debit" />
                            Debit
                        </Label>
                    </RadioGroup>
                    <InputError :message="form.errors.direction" />

                    <div class="flex flex-col gap-2">
                        <Label for="wallet-adjustment-amount">Amount in dollars</Label>
                        <Input
                            id="wallet-adjustment-amount"
                            v-model="form.amount"
                            inputmode="decimal"
                            placeholder="5.00"
                            data-testid="wallet-adjustment-amount"
                        />
                        <InputError :message="form.errors.amount" />
                    </div>

                    <div class="flex flex-col gap-2">
                        <Label for="wallet-adjustment-reason">Reason</Label>
                        <Textarea
                            id="wallet-adjustment-reason"
                            v-model="form.reason"
                            placeholder="Why are you adjusting this wallet?"
                            rows="3"
                            data-testid="wallet-adjustment-reason"
                        />
                        <InputError :message="form.errors.reason" />
                    </div>
                </div>

                <DialogFooter class="mx-2 mb-2">
                    <Button variant="ghost" type="button" data-testid="wallet-adjustment-cancel" @click="closeDialog">
                        Cancel
                    </Button>
                    <Button type="submit" data-testid="wallet-adjustment-submit" :loading="form.processing">
                        Adjust wallet
                    </Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
