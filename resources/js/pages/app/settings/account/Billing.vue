<script setup lang="ts">
import { Deferred, Head, router, useForm, usePage } from '@inertiajs/vue3';
import {
    IconDiscount,
    IconSparkles,
} from '@tabler/icons-vue';
import { computed } from 'vue';

import ChannelChargeDialog from '@/components/app/billing/ChannelChargeDialog.vue';
import ChannelPriceBreakdown from '@/components/app/billing/ChannelPriceBreakdown.vue';
import PaymentMethodList from '@/components/app/billing/PaymentMethodList.vue';
import PaymentsTable from '@/components/app/billing/PaymentsTable.vue';
import AutoTopUpForm from '@/components/app/billing/wallet/AutoTopUpForm.vue';
import WalletBalanceCard from '@/components/app/billing/wallet/WalletBalanceCard.vue';
import PageTabs from '@/components/PageTabs.vue';
import SettingsSection from '@/components/settings/SettingsSection.vue';
import { Badge, type BadgeVariants } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { TabsContent } from '@/components/ui/tabs';
import { useWalletTopUpReturn } from '@/composables/app/billing/useWalletTopUpReturn';
import { useMoveChannelPlan } from '@/composables/app/useMoveChannelPlan';
import date from '@/date';
import SettingsLayout from '@/layouts/SettingsLayout.vue';
import { blank, filled } from '@/lib/helpers';
import {
    checkout as checkoutRoute,
    portal,
} from '@/routes/app/billing';
import type { AuthPlan, SharedData } from '@/types';
import type { PaymentPage } from '@/types/app/payment';
import {
    isPricedPlanSlug,
    type ChannelCharge,
    type PlanOption,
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


const checkoutForm = useForm({});

const subscribe = (): void => {
    checkoutForm.post(checkoutRoute.url());
};

const canMoveToPerChannel = computed((): boolean => {
    if (!props.hasSubscription) {
        return false;
    }

    return !props.channels.bills_extra;
});

const { pendingMove, moveHttp, askToMove, dismissMove, confirmMove } =
    useMoveChannelPlan(() => router.reload());

const channelsToMove = computed((): number => {
    if (props.channels.connected > 0) {
        return props.channels.connected;
    }

    return 1;
});

const openMove = (): void => {
    askToMove({
        channels: channelsToMove.value,
        included: props.channels.included,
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
                                    v-if="canMoveToPerChannel"
                                    variant="outline"
                                    class="shrink-0"
                                    data-testid="billing-move-per-channel"
                                    @click="openMove"
                                >
                                    {{ $t('billing.current_plan.move_per_channel') }}
                                </Button>
                                <Button
                                    v-else-if="!hasSubscription"
                                    class="shrink-0"
                                    :loading="checkoutForm.processing"
                                    data-testid="billing-subscribe"
                                    @click="subscribe"
                                >
                                    {{ $t('billing.current_plan.subscribe') }}
                                </Button>
                            </div>
                        </div>
                        <Deferred
                            v-if="channels.bills_extra"
                            data="channelCharge"
                        >
                            <template #fallback>
                                <div
                                    class="border-t border-border bg-muted/40 px-5 py-4 sm:px-6"
                                >
                                    <Skeleton class="h-20 w-full" />
                                </div>
                            </template>
                            <ChannelPriceBreakdown
                                v-if="priceBreakdown"
                                :charge="priceBreakdown"
                            />
                        </Deferred>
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

                    <ChannelChargeDialog
                        :charge="pendingMove"
                        :processing="moveHttp.processing"
                        @confirm="confirmMove"
                        @cancel="dismissMove"
                    />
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

                    <PaymentMethodList :payment-methods="paymentMethods" />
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
