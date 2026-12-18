<script setup lang="ts">
import { computed } from 'vue';

import DatePicker from '@/components/DatePicker.vue';
import InputError from '@/components/InputError.vue';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Switch } from '@/components/ui/switch';
import { orEmpty } from '@/lib/admin/offers';
import { filled } from '@/lib/helpers';
import type { OfferFormValues } from '@/types/admin/billing';

defineProps<{
    errors: Partial<Record<keyof OfferFormValues, string>>;
}>();

const stripeCouponId = defineModel<string>('stripeCouponId', { required: true });
const trialDays = defineModel<string>('trialDays', { required: true });
const startsAt = defineModel<string>('startsAt', { required: true });
const endsAt = defineModel<string>('endsAt', { required: true });
const maxRedemptions = defineModel<string>('maxRedemptions', { required: true });
const requiresCard = defineModel<boolean>('requiresCard', { required: true });
const firstSubscriptionOnly = defineModel<boolean>('firstSubscriptionOnly', { required: true });
const allowPromotionCodes = defineModel<boolean>('allowPromotionCodes', { required: true });
const showBanner = defineModel<boolean>('showBanner', { required: true });
const isDefault = defineModel<boolean>('isDefault', { required: true });

const SWITCHES = [
    {
        field: 'is_default',
        model: isDefault,
        label: 'Default offer',
        hint: 'Claimed by owners who arrive without an offer link. Only one offer is the default: this takes it from the current one.',
    },
    {
        field: 'requires_card',
        model: requiresCard,
        label: 'Asks for a card',
        hint: 'Off with a trial: the trial starts without Stripe, and the plan is charged only when they subscribe.',
    },
    {
        field: 'first_subscription_only',
        model: firstSubscriptionOnly,
        label: 'First subscription only',
        hint: 'Skips accounts that were ever billed or already redeemed an offer.',
    },
    {
        field: 'allow_promotion_codes',
        model: allowPromotionCodes,
        label: 'Promotion code field',
        hint: 'Shows the field in Checkout. Not with a coupon: Stripe takes one or the other.',
    },
    {
        field: 'show_banner',
        model: showBanner,
        label: 'Shows the banner',
        hint: 'The Welcome plan step shows the offer’s name and headline.',
    },
] as const;

const hasEnd = computed(() => filled(endsAt.value));

const setStartsAt = (day: string | null): void => {
    startsAt.value = orEmpty(day);
};

const setEndsAt = (day: string | null): void => {
    endsAt.value = orEmpty(day);
};

const clearEndsAt = (): void => {
    endsAt.value = '';
};
</script>

<template>
    <div class="flex flex-col gap-5">
        <div class="grid gap-5 sm:grid-cols-2">
            <div class="flex flex-col gap-2">
                <Label for="offer-coupon">Stripe coupon</Label>
                <Input id="offer-coupon" v-model="stripeCouponId" placeholder="e.g. SPRING50" data-testid="admin-offer-coupon" />
                <InputError :message="errors.stripe_coupon_id" />
            </div>
            <div class="flex flex-col gap-2">
                <Label for="offer-trial">Trial days</Label>
                <Input id="offer-trial" v-model="trialDays" type="number" placeholder="None" data-testid="admin-offer-trial" />
                <InputError :message="errors.trial_days" />
            </div>
            <div class="flex flex-col gap-2" data-testid="admin-offer-starts">
                <Label for="offer-starts-at">Starts on</Label>
                <DatePicker
                    name="offer-starts-at"
                    :model-value="startsAt"
                    :show-time="false"
                    align="start"
                    placeholder="Pick a day"
                    @update:model-value="setStartsAt"
                />
                <InputError :message="errors.starts_at" />
            </div>
            <div class="flex flex-col gap-2" data-testid="admin-offer-ends">
                <div class="flex items-center justify-between">
                    <Label for="offer-ends-at">Ends on</Label>
                    <button
                        v-if="hasEnd"
                        type="button"
                        class="text-xs text-muted-foreground hover:text-foreground"
                        data-testid="admin-offer-ends-clear"
                        @click="clearEndsAt"
                    >
                        No end
                    </button>
                </div>
                <DatePicker
                    name="offer-ends-at"
                    :model-value="endsAt"
                    :show-time="false"
                    align="start"
                    placeholder="No end"
                    @update:model-value="setEndsAt"
                />
                <InputError :message="errors.ends_at" />
            </div>
            <div class="flex flex-col gap-2">
                <Label for="offer-limit">Redemption limit</Label>
                <Input id="offer-limit" v-model="maxRedemptions" type="number" placeholder="No limit" data-testid="admin-offer-limit" />
                <InputError :message="errors.max_redemptions" />
            </div>
        </div>

        <ul class="flex flex-col divide-y divide-border rounded-xl border border-border">
            <li v-for="item in SWITCHES" :key="item.field" class="flex items-start gap-3 px-4 py-3">
                <div class="grid min-w-0 flex-1 gap-0.5">
                    <Label :for="`offer-${item.field}`" class="text-sm">{{ item.label }}</Label>
                    <span class="text-xs text-muted-foreground">{{ item.hint }}</span>
                    <InputError :message="errors[item.field]" />
                </div>
                <Switch
                    :id="`offer-${item.field}`"
                    v-model="item.model.value"
                    :data-testid="`admin-offer-${item.field}`"
                />
            </li>
        </ul>
    </div>
</template>
