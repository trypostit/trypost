<script setup lang="ts">
import { IconCreditCard } from '@tabler/icons-vue';

import CardBrandLogo from '@/components/CardBrandLogo.vue';
import { Badge } from '@/components/ui/badge';
import date from '@/date';
import dayjs from '@/dayjs';
import { cardBrand } from '@/lib/cardBrands';
import { filled } from '@/lib/helpers';
import type { PaymentMethod } from '@/types/billing';

type Translate = (key: string, replacements?: Record<string, string>) => string;

defineProps<{
    paymentMethods: PaymentMethod[];
}>();

const isExpired = (paymentMethod: PaymentMethod): boolean => {
    const lastValidDay = dayjs()
        .year(paymentMethod.exp_year)
        .month(paymentMethod.exp_month - 1)
        .endOf('month');

    return dayjs().isAfter(lastValidDay);
};

const cardLabel = ($t: Translate, paymentMethod: PaymentMethod): string =>
    $t('billing.subscription.card_ending', {
        brand: cardBrand(paymentMethod.brand).name,
        last4: paymentMethod.last4,
    });

const expiryLabel = ($t: Translate, paymentMethod: PaymentMethod): string =>
    $t('billing.subscription.expires_on', {
        date: date.formatCardExpiry(
            paymentMethod.exp_month,
            paymentMethod.exp_year,
        ),
    });

const expiryClass = (paymentMethod: PaymentMethod): string => {
    if (isExpired(paymentMethod)) {
        return 'text-destructive-text';
    }

    return 'text-muted-foreground';
};
</script>

<template>
    <ul
        v-if="filled(paymentMethods)"
        class="divide-y divide-border overflow-hidden rounded-xl border border-border bg-card"
        data-testid="billing-payment-methods"
    >
        <li
            v-for="paymentMethod in paymentMethods"
            :key="paymentMethod.id"
            class="flex items-center gap-4 px-5 py-4"
            :data-testid="`billing-card-${paymentMethod.id}`"
        >
            <CardBrandLogo
                :brand="paymentMethod.brand"
                :data-testid="`billing-card-logo-${paymentMethod.id}`"
            />
            <div class="flex min-w-0 flex-1 flex-col gap-0.5">
                <p
                    class="truncate text-sm font-medium text-foreground tabular-nums"
                    data-testid="billing-card-label"
                >
                    {{ cardLabel($t, paymentMethod) }}
                </p>
                <p
                    class="text-xs tabular-nums"
                    :class="expiryClass(paymentMethod)"
                >
                    {{ expiryLabel($t, paymentMethod) }}
                </p>
            </div>
            <Badge
                v-if="isExpired(paymentMethod)"
                variant="destructive-subtle"
                :data-testid="`billing-card-expired-${paymentMethod.id}`"
            >
                {{ $t('billing.subscription.expired') }}
            </Badge>
            <Badge
                v-else-if="paymentMethod.is_default"
                variant="secondary"
                data-testid="billing-card-default"
            >
                {{ $t('billing.subscription.default') }}
            </Badge>
        </li>
    </ul>
    <div
        v-else
        class="flex items-center gap-4 rounded-xl border border-dashed border-border bg-card px-5 py-4"
    >
        <span
            class="inline-flex h-7 w-10 shrink-0 items-center justify-center rounded-[5px] bg-muted text-muted-foreground"
        >
            <IconCreditCard class="size-5" />
        </span>
        <p class="text-sm text-muted-foreground">
            {{ $t('billing.subscription.no_payment_method') }}
        </p>
    </div>
</template>
