<script setup lang="ts">
import { IconDiscount, IconDownload } from '@tabler/icons-vue';
import { computed, ref } from 'vue';

import DetailList from '@/components/admin/shared/DetailList.vue';
import EmptyMessage from '@/components/admin/shared/EmptyMessage.vue';
import StripeCustomerLink from '@/components/admin/users/profile/StripeCustomerLink.vue';
import WalletAdjustmentDialog from '@/components/admin/users/profile/WalletAdjustmentDialog.vue';
import UserAlert from '@/components/admin/users/UserAlert.vue';
import CardBrandLogo from '@/components/CardBrandLogo.vue';
import SettingsListRow from '@/components/settings/SettingsListRow.vue';
import SettingsSection from '@/components/settings/SettingsSection.vue';
import { Badge } from '@/components/ui/badge';
import type { BadgeVariant } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import date from '@/date';
import { humanize, joinFilled, orDash } from '@/lib/admin/format';
import { subscriptionState } from '@/lib/admin/subscriptions';
import { planName } from '@/lib/admin/users';
import { cardBrand } from '@/lib/cardBrands';
import { blank, filled, transform } from '@/lib/helpers';
import { MISSING_VALUE } from '@/lib/utils';
import type { AdminDetailRow } from '@/types/admin/shared';
import type { AdminAccountBilling, AdminWallet, AdminWalletTransaction } from '@/types/admin/users';

const props = defineProps<{
    data: AdminAccountBilling;
    userId: string;
    userName: string;
}>();

type Subscription = NonNullable<AdminAccountBilling['subscription']>;
type Stripe = NonNullable<AdminAccountBilling['stripe']>;
type Discount = NonNullable<Stripe['discount']>;

const INCOMPLETE_MESSAGE = 'Incomplete: the first payment never went through.';

const OVERDUE_MESSAGES: Record<string, string> = {
    past_due: 'Payment overdue: the last invoice failed and Stripe is retrying it. The user keeps app access while it retries.',
    unpaid: 'Unpaid: Stripe stopped retrying the last invoice.',
    incomplete: INCOMPLETE_MESSAGE,
    incomplete_expired: INCOMPLETE_MESSAGE,
};

const overdueMessage = computed((): string | null => {
    const message = transform(props.data.subscription, (current) => OVERDUE_MESSAGES[current.state]);

    if (filled(message)) {
        return message;
    }

    return null;
});

const stripeError = computed((): string | null => transform(props.data.stripe, (stripe) => stripe.error));

const subscriptionBadge = computed(() => transform(props.data.subscription, (current) => subscriptionState(current.state)));

const cards = computed(() =>
    transform(props.data.stripe, (stripe) => stripe.cards, []).map((card) => ({
        id: card.id,
        brand: card.brand,
        label: `${cardBrand(card.brand).name} •••• ${card.last4}`,
        expiry: `Expires ${date.formatCardExpiry(card.exp_month, card.exp_year)}`,
        isDefault: card.is_default,
    })),
);

const subscriptionEndRow = (current: Subscription): AdminDetailRow => {
    if (filled(current.ended_at)) {
        return { key: 'end', label: 'Ended on', value: date.formatDateTime(current.ended_at) };
    }

    return { key: 'end', label: 'Cancels on', value: date.formatDateTime(current.cancels_at) };
};

const subscriptionRows = computed((): AdminDetailRow[] => {
    const current = props.data.subscription;

    if (filled(current)) {
        return [
            { key: 'interval', label: 'Billed', value: humanize(current.interval) },
            { key: 'started', label: 'Subscribed', value: date.formatDateTime(current.started_at) },
            { key: 'trial', label: 'Trial ends', value: date.formatDateTime(current.trial_ends_at) },
            subscriptionEndRow(current),
        ];
    }

    return [];
});

const channelsSummary = computed((): string => {
    const { connected, included, bills_extra: billsExtra } = props.data.channels;

    if (billsExtra) {
        return `${connected} connected, ${included} included`;
    }

    return `${connected} connected, up to ${included}`;
});

const billedChannels = computed((): string => {
    if (!props.data.channels.bills_extra) {
        return 'Flat price';
    }

    if (blank(props.data.channels.billed)) {
        return MISSING_VALUE;
    }

    return String(props.data.channels.billed);
});

const planRows = computed((): AdminDetailRow[] => [
    { key: 'plan', label: 'Plan', value: planName(props.data.plan) },
    { key: 'channels', label: 'Channels', value: channelsSummary.value },
    { key: 'billed', label: 'Channels billed', value: billedChannels.value },
    { key: 'status', label: 'Subscription' },
    ...subscriptionRows.value,
    { key: 'generic-trial', label: 'Trial without a card ends', value: date.formatDateTime(props.data.account.generic_trial_ends_at) },
    { key: 'access', label: 'App access' },
    { key: 'stripe-id', label: 'Stripe customer' },
]);

const discountSummary = (discount: Discount): string => joinFilled([discount.value, discount.name]);

const discountRows = (discount: Discount): AdminDetailRow[] => [
    { key: 'coupon', label: 'Coupon', value: orDash(discount.name) },
    { key: 'amount', label: 'Discount', value: discount.value },
    { key: 'duration', label: 'Duration', value: humanize(discount.duration) },
    { key: 'ends', label: 'Ends', value: date.formatDateTime(discount.ends_at) },
    { key: 'code', label: 'Promotion code', value: orDash(discount.promotion_code) },
];

const offerState = (redeemedAt: string | null): string => {
    if (filled(redeemedAt)) {
        return `Redeemed ${date.formatDate(redeemedAt)}`;
    }

    return 'Claimed, not redeemed';
};

const INVOICE_VARIANTS: Record<string, BadgeVariant> = {
    paid: 'success',
    open: 'destructive-subtle',
    uncollectible: 'destructive-subtle',
};

const invoiceVariant = (status: string): BadgeVariant => {
    const variant = INVOICE_VARIANTS[status];

    if (filled(variant)) {
        return variant;
    }

    return 'secondary';
};

const isAdjustmentDialogOpen = ref(false);

const openAdjustmentDialog = (): void => {
    isAdjustmentDialogOpen.value = true;
};

const walletRows = (wallet: AdminWallet): AdminDetailRow[] => [
    { key: 'balance', label: 'Balance', value: wallet.balance },
    { key: 'auto-top-up', label: 'Auto top-up', value: wallet.auto_top_up },
];

const transactionDetail = (transaction: AdminWalletTransaction): string => {
    const createdAt = date.formatDateTime(transaction.created_at);

    if (filled(transaction.reason)) {
        return `${createdAt} · ${transaction.reason} (${orDash(transaction.actor)})`;
    }

    return createdAt;
};

const usedDiscountLabel = (used: Stripe['used_discounts'][number]): string => {
    const off = `${used.amount_off} off the invoice of ${date.formatDate(used.invoice_date)}`;

    if (filled(used.name)) {
        return `${used.name}: ${off}`;
    }

    return `Coupon: ${off}`;
};
</script>

<template>
    <div class="flex flex-col gap-10" data-testid="admin-user-billing">
        <UserAlert v-if="filled(stripeError)" data-testid="admin-user-billing-stripe-error">
            Couldn't read Stripe: {{ stripeError }}
        </UserAlert>

        <UserAlert v-if="filled(overdueMessage)" data-testid="admin-user-billing-overdue">
            {{ overdueMessage }}
        </UserAlert>

        <UserAlert v-if="filled(data.wallet?.ledger_mismatch)" data-testid="admin-user-wallet-mismatch">
            <template v-if="filled(data.wallet.ledger_mismatch.difference)">
                The ledger does not add up: it sums to {{ data.wallet.ledger_mismatch.ledger_sum }}, a difference of
                {{ data.wallet.ledger_mismatch.difference }} from the balance.
            </template>
            Failed checks: {{ data.wallet.ledger_mismatch.failed_checks }}.
        </UserAlert>

        <SettingsSection v-if="filled(data.wallet)" title="Balance">
            <div class="flex flex-col gap-4">
                <DetailList :rows="walletRows(data.wallet)" test-id="admin-user-wallet" />
                <div>
                    <Button variant="outline" data-testid="admin-user-wallet-adjust" @click="openAdjustmentDialog">
                        Adjust balance
                    </Button>
                </div>
                <EmptyMessage v-if="blank(data.wallet.transactions)">No balance activity.</EmptyMessage>
                <ul
                    v-else
                    class="divide-y divide-border overflow-hidden rounded-xl border border-border bg-card"
                    data-testid="admin-user-wallet-transactions"
                >
                    <li
                        v-for="transaction in data.wallet.transactions"
                        :key="transaction.id"
                        class="flex items-center gap-3 px-5 py-3 sm:px-6"
                    >
                        <span class="flex min-w-0 flex-1 flex-col">
                            <span class="text-sm text-foreground">{{ transaction.label }}</span>
                            <span class="truncate text-xs text-muted-foreground">{{ transactionDetail(transaction) }}</span>
                        </span>
                        <span class="text-sm text-foreground tabular-nums">{{ transaction.amount }}</span>
                        <span class="w-24 text-right text-xs text-muted-foreground tabular-nums">{{
                            transaction.balance_after
                        }}</span>
                    </li>
                </ul>
            </div>
        </SettingsSection>

        <SettingsSection title="Subscription">
            <DetailList :rows="planRows" test-id="admin-user-billing-plan">
                <template #row-status>
                    <Badge v-if="filled(subscriptionBadge)" :variant="subscriptionBadge.variant">{{
                        subscriptionBadge.label
                    }}</Badge>
                    <span v-else>No subscription</span>
                </template>
                <template #row-stripe-id>
                    <StripeCustomerLink v-if="filled(data.account.stripe_id)" :customer-id="data.account.stripe_id" />
                    <span v-else>{{ MISSING_VALUE }}</span>
                </template>
                <template #row-channels>
                    <span class="inline-flex items-center gap-2">
                        {{ channelsSummary }}
                        <Badge
                            v-if="data.channels.must_review"
                            variant="destructive-subtle"
                            data-testid="admin-user-billing-must-review"
                            >Must review</Badge
                        >
                    </span>
                </template>
                <template #row-access>
                    <Badge v-if="data.account.has_app_access" variant="success">Yes</Badge>
                    <Badge v-else variant="secondary">No</Badge>
                </template>
            </DetailList>
        </SettingsSection>

        <template v-if="filled(data.stripe)">
            <SettingsSection title="Discount" description="Read from Stripe.">
                <div v-if="filled(data.stripe.discount)" class="flex flex-col gap-3">
                    <p
                        class="flex items-center gap-1.5 text-sm font-emphasis text-foreground"
                        data-testid="admin-user-billing-discount-summary"
                    >
                        <IconDiscount class="size-4 shrink-0 text-success-text" />
                        {{ discountSummary(data.stripe.discount) }}
                    </p>
                    <DetailList :rows="discountRows(data.stripe.discount)" test-id="admin-user-billing-discount" />
                </div>
                <EmptyMessage v-else>No discount on the subscription now.</EmptyMessage>
                <div v-if="filled(data.stripe.used_discounts)" class="mt-4 flex flex-col gap-2">
                    <p class="text-xs font-medium text-muted-foreground">Used on past invoices</p>
                    <ul class="flex flex-col gap-2" data-testid="admin-user-billing-used-discounts">
                        <li
                            v-for="(used, index) in data.stripe.used_discounts"
                            :key="index"
                            class="flex items-center gap-2 rounded-xl border border-border bg-card px-4 py-3 text-sm text-foreground"
                        >
                            <IconDiscount class="size-4 shrink-0 text-muted-foreground" />
                            {{ usedDiscountLabel(used) }}
                        </li>
                    </ul>
                </div>
            </SettingsSection>

            <SettingsSection title="Cards" description="Read from Stripe.">
                <EmptyMessage v-if="blank(data.stripe.cards)">No card saved in Stripe.</EmptyMessage>
                <ul v-else class="flex flex-col gap-2" data-testid="admin-user-billing-cards">
                    <SettingsListRow v-for="card in cards" :key="card.id">
                        <template #media>
                            <CardBrandLogo :brand="card.brand" />
                        </template>
                        <p class="text-sm font-emphasis text-foreground">
                            {{ card.label }}
                        </p>
                        <p class="text-xs text-muted-foreground">
                            {{ card.expiry }}
                        </p>
                        <template #actions>
                            <Badge v-if="card.isDefault">Default</Badge>
                        </template>
                    </SettingsListRow>
                </ul>
            </SettingsSection>

            <SettingsSection title="Invoices">
                <EmptyMessage v-if="blank(data.stripe.invoices)">No invoices.</EmptyMessage>
                <ul
                    v-else
                    class="divide-y divide-border overflow-hidden rounded-xl border border-border bg-card"
                >
                    <li
                        v-for="invoice in data.stripe.invoices"
                        :key="invoice.id"
                        class="flex items-center gap-3 px-5 py-3 sm:px-6"
                    >
                        <span class="flex-1 text-sm text-foreground tabular-nums">{{
                            date.formatDate(invoice.date)
                        }}</span>
                        <span class="text-sm text-foreground tabular-nums">{{
                            invoice.total
                        }}</span>
                        <Badge :variant="invoiceVariant(invoice.status)">{{
                            humanize(invoice.status)
                        }}</Badge>
                        <Button
                            v-if="filled(invoice.invoice_pdf)"
                            variant="ghost"
                            size="icon"
                            as="a"
                            :href="invoice.invoice_pdf"
                            target="_blank"
                            rel="noopener"
                            class="text-muted-foreground"
                            aria-label="Download invoice"
                        >
                            <IconDownload class="size-4" />
                        </Button>
                    </li>
                </ul>
            </SettingsSection>
        </template>
        <SettingsSection v-else title="Cards" description="Read from Stripe.">
            <EmptyMessage>No Stripe customer.</EmptyMessage>
        </SettingsSection>

        <SettingsSection title="Offers">
            <EmptyMessage v-if="blank(data.offers)">No offers claimed.</EmptyMessage>
            <ul
                v-else
                class="divide-y divide-border overflow-hidden rounded-xl border border-border bg-card"
            >
                <li
                    v-for="offer in data.offers"
                    :key="offer.slug"
                    class="flex items-center justify-between gap-3 px-5 py-3 sm:px-6"
                >
                    <span class="text-sm font-emphasis text-foreground">{{
                        offer.slug
                    }}</span>
                    <span class="text-xs text-muted-foreground">{{
                        offerState(offer.redeemed_at)
                    }}</span>
                </li>
            </ul>
        </SettingsSection>

        <WalletAdjustmentDialog v-model:open="isAdjustmentDialogOpen" :user-id="userId" :user-name="userName" />
    </div>
</template>
