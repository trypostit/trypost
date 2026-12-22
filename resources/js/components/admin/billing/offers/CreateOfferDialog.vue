<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';

import OfferFormFields from '@/components/admin/billing/offers/OfferFormFields.vue';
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
import { blankOfferForm } from '@/lib/admin/offers';
import { store as offersStore } from '@/routes/admin/billing/offers';

const props = defineProps<{
    today: string;
}>();

const open = defineModel<boolean>('open', { default: false });

const blank = () => ({ slug: '', ...blankOfferForm(props.today) });

const form = useForm(blank());

watch(open, (isOpen) => {
    if (isOpen) {
        form.defaults(blank());
        form.reset();
        form.clearErrors();
    }
});

const closeDialog = (): void => {
    open.value = false;
};

const submit = (): void => {
    form.post(offersStore.url(), { preserveScroll: true, onSuccess: closeDialog });
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent data-testid="admin-offer-dialog" class="gap-0 p-0 sm:max-w-xl">
            <form @submit.prevent="submit">
                <div class="flex flex-col gap-1.5 px-8 pt-7 pb-5">
                    <DialogTitle class="font-sans text-base font-emphasis">New offer</DialogTitle>
                    <DialogDescription class="text-sm text-muted-foreground">
                        Its copy lives in lang/&lt;locale&gt;/offers.php and ships with a deploy.
                        Ads and emails link to /register?offer=slug.
                    </DialogDescription>
                </div>

                <div class="flex max-h-[60dvh] flex-col gap-5 overflow-y-auto px-8 pb-6">
                    <div class="flex flex-col gap-2">
                        <Label for="offer-slug">Slug</Label>
                        <Input id="offer-slug" v-model="form.slug" placeholder="e.g. spring-sale" data-testid="admin-offer-slug" />
                        <InputError :message="form.errors.slug" />
                    </div>
                    <OfferFormFields
                        v-model:stripe-coupon-id="form.stripe_coupon_id"
                        v-model:trial-days="form.trial_days"
                        v-model:starts-at="form.starts_at"
                        v-model:ends-at="form.ends_at"
                        v-model:max-redemptions="form.max_redemptions"
                        v-model:requires-card="form.requires_card"
                        v-model:first-subscription-only="form.first_subscription_only"
                        v-model:allow-promotion-codes="form.allow_promotion_codes"
                        v-model:show-banner="form.show_banner"
                        v-model:is-default="form.is_default"
                        :errors="form.errors"
                    />
                </div>

                <DialogFooter class="mx-2 mb-2">
                    <Button variant="ghost" type="button" @click="closeDialog">Cancel</Button>
                    <Button type="submit" :loading="form.processing" data-testid="admin-offer-submit">Create offer</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
