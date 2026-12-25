<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';

import OfferFormFields from '@/components/admin/billing/offers/OfferFormFields.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import { blankOfferForm, offerFormValues } from '@/lib/admin/offers';
import { update as offersUpdate } from '@/routes/admin/billing/offers';
import type { AdminOffer } from '@/types/admin/billing';

const props = defineProps<{
    offer: AdminOffer;
}>();

const open = defineModel<boolean>('open', { default: false });

const form = useForm(blankOfferForm(''));

watch(
    [() => props.offer, open],
    ([offer, isOpen]) => {
        if (isOpen) {
            form.defaults(offerFormValues(offer));
            form.reset();
            form.clearErrors();
        }
    },
    { immediate: true },
);

const title = computed((): string => `Edit ${props.offer.slug}`);

const closeDialog = (): void => {
    open.value = false;
};

const submit = (): void => {
    form.put(offersUpdate.url(props.offer.id), { preserveScroll: true, onSuccess: closeDialog });
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent data-testid="admin-offer-dialog" class="gap-0 p-0 sm:max-w-xl">
            <form @submit.prevent="submit">
                <div class="flex flex-col gap-1.5 px-8 pt-7 pb-5">
                    <DialogTitle class="font-sans text-base font-emphasis">{{ title }}</DialogTitle>
                    <DialogDescription class="text-sm text-muted-foreground">
                        Its copy lives in lang/&lt;locale&gt;/offers.php and ships with a deploy.
                        Ads and emails link to /register?offer=slug.
                    </DialogDescription>
                </div>

                <div class="flex max-h-[60dvh] flex-col gap-5 overflow-y-auto px-8 pb-6">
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
                    <Button type="submit" :loading="form.processing" data-testid="admin-offer-submit">Save offer</Button>
                </DialogFooter>
            </form>
        </DialogContent>
    </Dialog>
</template>
