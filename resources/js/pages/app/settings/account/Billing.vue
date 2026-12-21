<script setup lang="ts">
import { Deferred, Head, useForm, usePage } from '@inertiajs/vue3';
import {
    IconCreditCard,
    IconDiscount,
    IconSparkles,
} from '@tabler/icons-vue';
import { computed, ref } from 'vue';

import ChannelPriceBreakdown from '@/components/app/billing/ChannelPriceBreakdown.vue';
import PaymentsTable from '@/components/app/billing/PaymentsTable.vue';
import PlanPicker from '@/components/app/billing/PlanPicker.vue';
import AutoTopUpForm from '@/components/app/billing/wallet/AutoTopUpForm.vue';
import WalletBalanceCard from '@/components/app/billing/wallet/WalletBalanceCard.vue';
import CardBrandLogo from '@/components/CardBrandLogo.vue';
import PageTabs from '@/components/PageTabs.vue';
import SettingsSection from '@/components/settings/SettingsSection.vue';
import { Badge, type BadgeVariants } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Skeleton } from '@/components/ui/skeleton';
import { TabsContent } from '@/components/ui/tabs';
import { useWalletTopUpReturn } from '@/composables/app/billing/useWalletTopUpReturn';
import date from '@/date';
import SettingsLayout from '@/layouts/SettingsLayout.vue';
import { cardBrand } from '@/lib/cardBrands';
import { blank, filled } from '@/lib/helpers';
import {
    changePlan as changePlanRoute,
    checkout as checkoutRoute,
    portal,
} from '@/routes/app/billing';
import type { AuthPlan, SharedData } from '@/types';
import type { PaymentPage } from '@/types/app/payment';
import {
    deniedPlanIdsFor,
    isPricedPlanSlug,
    type PlanOption,
    type ChannelCharge,
} from '@/types/app/plan';
import type { Wallet } from '@/types/app/wallet';
import { DEFAULT_BILLING_INTERVAL, type BillingInterval } from '@/types/billing';
import type {
    PaymentMethod,
    Subscription,
    SubscriptionDiscount,
} from '@/types/billing';

type BillingTab = 'plan' | 'payments' | 'balance';

const BILLING_TABS: BillingTab[] = ['plan', 'payments', 'balance'];

const BILLING_TABS_WITHOUT_WALLET: BillingTab[] = ['plan', 'payments'];

type SubscriptionStatus = 'trial' | 'past_due' | 'cancelling' | 'active';

const STATUS_BADGES: Record<SubscriptionStatus, BadgeVariants['variant']> = {
    active: 'success',
    trial: 'info',
    cancelling: 'warning',
    past_due: 'destructive-subtle',
};

const props = defineProps<{
    hasSubscription: boolean;
    onTrial: boolean;
    trialEndsAt: string | null;
    subscription: Subscription | null;
    plan: PlanOption | null;
    workspaceCount: number;
    channels: { connected: number; included: number; bills_extra: boolean };
    channelCharge?: ChannelCharge | null;
    paymentMethods: PaymentMethod[];
    discount: SubscriptionDiscount | null;
    wallet: Wallet | null;
    payments?: PaymentPage;
    tab: string;
    returnedFromTopUp: boolean;
}>();

const walletBalance = (): string | null => {
    if (filled(props.wallet)) {
        return props.wallet.balance;
    }

    return null;
};

useWalletTopUpReturn(walletBalance, props.returnedFromTopUp);

const billingTabs = computed((): BillingTab[] => {
    if (blank(props.wallet)) {
        return BILLING_TABS_WITHOUT_WALLET;
    }

    return BILLING_TABS;
});

const discountKey = computed((): string => {
    if (props.discount?.duration === 'once') {
        return 'billing.current_plan.discount_once';
    }

    return props.discount?.ends_at
        ? 'billing.current_plan.discount_until'
        : 'billing.current_plan.discount_forever';
});

const page = usePage<SharedData>();
const plans = computed((): PlanOption[] => page.props.plans ?? []);
const authPlan = computed((): AuthPlan | null => page.props.auth.plan);
const currentInterval = computed(
    (): BillingInterval => authPlan.value?.interval ?? DEFAULT_BILLING_INTERVAL,
);

const subscriptionStatus = computed((): SubscriptionStatus | null => {
    if (props.subscription?.stripe_status === 'past_due') {
        return 'past_due';
    }

    if (props.subscription?.ends_at) {
        return 'cancelling';
    }

    if (props.onTrial) {
        return 'trial';
    }

    if (props.subscription?.stripe_status === 'active') {
        return 'active';
    }

    return null;
});

const deniedPlanIds = computed((): string[] =>
    deniedPlanIdsFor(plans.value, props.workspaceCount),
);

const selectedInterval = ref<BillingInterval>(currentInterval.value);
const isPlanDialogOpen = ref(false);

const priceKey = computed((): string | null => {
    if (!props.plan || !isPricedPlanSlug(props.plan.slug)) {
        return null;
    }

    return `billing.subscribe.prices.${props.plan.slug}.${currentInterval.value === 'yearly' ? 'yearly' : 'monthly'}`;
});

const channelsKey = computed((): string => {
    if (props.channels.bills_extra) {
        return 'billing.current_plan.channels_connected';
    }

    return 'billing.current_plan.channels_capped';
});

const priceBreakdown = computed((): ChannelCharge | null => {
    const charge = props.channelCharge;

    if (!filled(charge)) {
        return null;
    }

    if (blank(charge.tiers)) {
        return null;
    }

    return charge;
});

const channelsReplacements = computed(
    (): Record<string, string> => ({
        count: String(props.channels.connected),
        included: String(props.channels.included),
    }),
);

const priceSuffixKey = computed((): string =>
    currentInterval.value === 'yearly'
        ? 'billing.plans.per_year'
        : 'billing.plans.per_month',
);


const planForm = useForm<{
    plan_id: string | null;
    interval: BillingInterval;
}>({
    plan_id: null,
    interval: DEFAULT_BILLING_INTERVAL,
});

const openPlanDialog = (): void => {
    selectedInterval.value = currentInterval.value;
    isPlanDialogOpen.value = true;
};

const closePlanDialog = (): void => {
    isPlanDialogOpen.value = false;
};

const checkoutForm = useForm({});

const subscribe = (): void => {
    checkoutForm.post(checkoutRoute.url());
};

const selectPlan = (planId: string): void => {
    if (planForm.processing) {
        return;
    }

    planForm.plan_id = planId;
    planForm.interval = selectedInterval.value;
    planForm.post(changePlanRoute.url(), {
        preserveScroll: true,
        onSuccess: closePlanDialog,
    });
};
</script>

<template>
    <Head :title="$t('billing.title')" />

    <SettingsLayout :title="$t('billing.title')">
        <PageTabs
            :model-value="tab"
            :tabs="billingTabs"
            test-id-prefix="billing-tab"
            class="flex flex-col gap-8"
            keeps-tab-in-url
            loads-tab-props
        >
            <template #label="{ tab }">{{ $t(`billing.tabs.${tab}`) }}</template>

            <TabsContent value="plan" class="flex flex-col gap-10">
                <SettingsSection
                    v-if="hasSubscription || onTrial"
                    :title="$t('billing.plans.current')"
                >
                    <div
                        class="overflow-hidden rounded-xl border border-border bg-card"
                        data-testid="billing-current-plan"
                    >
                        <div class="flex flex-col gap-5 p-5 sm:p-6">
                            <div class="flex flex-wrap items-start justify-between gap-4">
                                <div class="flex min-w-0 flex-col gap-3">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p
                                            class="text-lg leading-tight font-emphasis text-foreground"
                                            data-testid="billing-current-plan-name"
                                        >
                                            {{ plan?.name }}
                                        </p>
                                        <Badge
                                            v-if="subscriptionStatus"
                                            :variant="STATUS_BADGES[subscriptionStatus]"
                                            data-testid="billing-current-plan-badge"
                                        >
                                            {{
                                                $t(
                                                    `billing.current_plan.statuses.${subscriptionStatus}`,
                                                )
                                            }}
                                        </Badge>
                                    </div>
                                    <Deferred
                                        v-if="channels.bills_extra"
                                        data="channelCharge"
                                    >
                                        <template #fallback>
                                            <Skeleton class="h-8 w-24" />
                                        </template>
                                        <p
                                            class="flex items-baseline gap-1 tabular-nums"
                                            data-testid="billing-current-plan-price"
                                        >
                                            <span
                                                class="text-3xl leading-none font-emphasis tracking-tight text-foreground [word-spacing:-0.15em]"
                                            >
                                                {{ channelCharge?.monthly }}
                                            </span>
                                            <span
                                                class="text-sm text-muted-foreground"
                                            >
                                                {{ $t('billing.plans.per_month') }}
                                            </span>
                                        </p>
                                    </Deferred>
                                    <p
                                        v-else-if="priceKey"
                                        class="flex items-baseline gap-1 tabular-nums"
                                        data-testid="billing-current-plan-price"
                                    >
                                        <span
                                            class="text-3xl leading-none font-emphasis tracking-tight text-foreground [word-spacing:-0.15em]"
                                        >
                                            {{ $t(priceKey) }}
                                        </span>
                                        <span class="text-sm text-muted-foreground">
                                            {{ $t(priceSuffixKey) }}
                                        </span>
                                    </p>
                                    <p
                                        v-if="plan"
                                        class="text-sm text-muted-foreground"
                                        data-testid="billing-current-plan-channels"
                                    >
                                        {{ $t(channelsKey, channelsReplacements) }}
                                    </p>
                                    <p
                                        v-if="discount"
                                        class="flex items-center gap-1.5 text-sm text-muted-foreground"
                                        data-testid="billing-current-plan-discount"
                                    >
                                        <IconDiscount
                                            class="size-4 shrink-0 text-success-text"
                                        />
                                        {{
                                            $t(discountKey, {
                                                discount: discount.value,
                                                date: date.formatDate(discount.ends_at),
                                            })
                                        }}
                                    </p>
                                </div>
                                <Button
                                    v-if="hasSubscription"
                                    variant="outline"
                                    class="shrink-0"
                                    data-testid="billing-change-plan"
                                    @click="openPlanDialog"
                                >
                                    {{ $t('billing.current_plan.change') }}
                                </Button>
                                <Button
                                    v-else
                                    class="shrink-0"
                                    :loading="checkoutForm.processing"
                                    data-testid="billing-subscribe"
                                    @click="subscribe"
                                >
                                    {{ $t('billing.current_plan.subscribe') }}
                                </Button>
                            </div>
                            <Deferred
                                v-if="channels.bills_extra"
                                data="channelCharge"
                            >
                                <template #fallback>
                                    <Skeleton class="h-40 w-full" />
                                </template>
                                <ChannelPriceBreakdown
                                    v-if="priceBreakdown"
                                    :charge="priceBreakdown"
                                />
                            </Deferred>
                        </div>
                        <p
                            v-if="subscriptionStatus === 'trial' && trialEndsAt"
                            class="flex items-center gap-1.5 border-t border-border bg-muted/40 px-5 py-3 text-sm text-muted-foreground sm:px-6"
                            data-testid="billing-current-plan-status"
                        >
                            <IconSparkles
                                class="size-4 shrink-0 text-primary-text"
                                data-testid="billing-current-plan-trial-icon"
                            />
                            {{
                                $t('billing.current_plan.trial_until', {
                                    date: date.formatDateTime(trialEndsAt),
                                })
                            }}
                        </p>
                        <p
                            v-else-if="
                                subscriptionStatus === 'cancelling' &&
                                subscription?.ends_at
                            "
                            class="border-t border-border bg-muted/40 px-5 py-3 text-sm text-muted-foreground sm:px-6"
                            data-testid="billing-current-plan-status"
                        >
                            {{
                                $t('billing.current_plan.cancelled', {
                                    date: date.formatDate(subscription.ends_at),
                                })
                            }}
                        </p>
                        <p
                            v-else-if="subscriptionStatus === 'past_due'"
                            class="border-t border-border bg-muted/40 px-5 py-3 text-sm text-muted-foreground sm:px-6"
                            data-testid="billing-current-plan-status"
                        >
                            {{ $t('billing.past_due_notice.description') }}
                        </p>
                    </div>

                    <Dialog v-model:open="isPlanDialogOpen">
                        <DialogContent
                            class="sm:max-w-3xl"
                            data-testid="billing-plan-dialog"
                        >
                            <DialogHeader>
                                <DialogTitle>
                                    {{ $t('billing.current_plan.change') }}
                                </DialogTitle>
                                <DialogDescription>
                                    {{ $t('billing.plans.description') }}
                                </DialogDescription>
                            </DialogHeader>
                            <PlanPicker
                                :plans="plans"
                                v-model:interval="selectedInterval"
                                :current-plan-id="plan?.id ?? null"
                                :current-interval="currentInterval"
                                :disabled-plan-ids="deniedPlanIds"
                                :processing="planForm.processing"
                                @select="selectPlan"
                            />
                        </DialogContent>
                    </Dialog>
                </SettingsSection>

                <SettingsSection
                    v-if="hasSubscription"
                    :title="$t('billing.subscription.title')"
                    :description="$t('billing.subscription.description')"
                >
                    <template #actions>
                        <Button
                            as="a"
                            variant="outline"
                            :href="portal.url()"
                            data-testid="billing-manage-stripe"
                        >
                            {{ $t('billing.subscription.manage_stripe') }}
                        </Button>
                    </template>

                    <ul
                        v-if="paymentMethods.length > 0"
                        class="divide-y divide-border overflow-hidden rounded-xl border border-border bg-card"
                        data-testid="billing-payment-methods"
                    >
                        <li
                            v-for="paymentMethod in paymentMethods"
                            :key="paymentMethod.id"
                            class="flex items-center gap-3 px-4 py-3"
                            :data-testid="`billing-card-${paymentMethod.id}`"
                        >
                            <CardBrandLogo
                                :brand="paymentMethod.brand"
                                :data-testid="`billing-card-logo-${paymentMethod.id}`"
                            />
                            <div class="flex min-w-0 flex-1 flex-col">
                                <p
                                    class="flex flex-wrap items-center gap-1.5 text-[13px] leading-5 font-emphasis text-foreground"
                                    data-testid="billing-card-label"
                                >
                                    {{ cardBrand(paymentMethod.brand).name }}
                                    <span class="tabular-nums">•••• {{ paymentMethod.last4 }}</span>
                                    <Badge
                                        v-if="paymentMethod.is_default"
                                        variant="secondary"
                                        data-testid="billing-card-default"
                                    >
                                        {{ $t('billing.subscription.default') }}
                                    </Badge>
                                </p>
                                <p class="text-xs leading-4 text-muted-foreground tabular-nums">
                                    {{
                                        $t('billing.subscription.expires_on', {
                                            date: date.formatCardExpiry(
                                                paymentMethod.exp_month,
                                                paymentMethod.exp_year,
                                            ),
                                        })
                                    }}
                                </p>
                            </div>
                        </li>
                    </ul>
                    <div
                        v-else
                        class="flex items-center gap-3 rounded-xl border border-border bg-card px-4 py-3"
                    >
                        <span
                            class="inline-flex h-7 w-11 shrink-0 items-center justify-center rounded-md bg-muted text-muted-foreground"
                        >
                            <IconCreditCard class="size-5" />
                        </span>
                        <p class="text-sm text-muted-foreground">
                            {{ $t('billing.subscription.no_payment_method') }}
                        </p>
                    </div>
                </SettingsSection>
            </TabsContent>

            <TabsContent value="payments">
                <PaymentsTable :payments="payments" />
            </TabsContent>

            <TabsContent
                v-if="filled(wallet)"
                value="balance"
                class="flex flex-col gap-10"
            >
                <WalletBalanceCard
                    :wallet="wallet"
                    :is-subscribing="checkoutForm.processing"
                    @subscribe="subscribe"
                />

                <AutoTopUpForm
                    v-if="wallet.can_top_up"
                    :auto-top-up="wallet.auto_top_up"
                    :has-card="wallet.has_card"
                />
            </TabsContent>
        </PageTabs>
    </SettingsLayout>
</template>
