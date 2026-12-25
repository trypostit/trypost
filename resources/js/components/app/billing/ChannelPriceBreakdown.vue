<script setup lang="ts">
import { tierRange } from '@/lib/app/channelPriceTiers';
import { filled } from '@/lib/helpers';
import type { ChannelCharge, ChannelPriceTier } from '@/types/app/plan';

type Translate = (key: string, replacements?: Record<string, string>) => string;

defineProps<{
    charge: ChannelCharge;
}>();

const isPartialFlatTier = (tier: ChannelPriceTier): boolean => {
    if (!tier.flat) {
        return false;
    }

    return tier.channels !== tier.up_to;
};

const flatDetail = ($t: Translate, tier: ChannelPriceTier): string =>
    $t('billing.current_plan.breakdown.flat', { size: String(tier.up_to) });

const tierDetail = ($t: Translate, tier: ChannelPriceTier): string => {
    if (isPartialFlatTier(tier)) {
        return flatDetail($t, tier);
    }

    if (filled(tier.unit_price)) {
        return $t('billing.current_plan.breakdown.each', {
            count: String(tier.channels),
            price: tier.unit_price,
        });
    }

    return flatDetail($t, tier);
};
</script>

<template>
    <div
        class="px-8 pt-2 pb-6"
        data-testid="channel-price-breakdown"
    >
        <p class="text-sm font-medium text-foreground">
            {{ $t('billing.current_plan.breakdown.title') }}
        </p>

        <ul class="mt-2 divide-y divide-border">
            <li
                v-for="tier in charge.tiers"
                :key="tier.from"
                class="grid grid-cols-[1fr_auto] gap-x-6 gap-y-0.5 py-3 sm:grid-cols-[1fr_auto_7rem] sm:items-baseline"
                :data-testid="`channel-price-breakdown-tier-${tier.from}`"
            >
                <span class="text-sm text-foreground">
                    {{ tierRange($t, tier) }}
                </span>
                <span
                    class="col-start-1 text-sm text-muted-foreground tabular-nums sm:col-start-2 sm:row-start-1 sm:text-end"
                >
                    {{ tierDetail($t, tier) }}
                </span>
                <span
                    class="col-start-2 row-start-1 text-end text-sm text-foreground tabular-nums sm:col-start-3"
                >
                    {{ tier.amount }}
                </span>
            </li>
        </ul>

        <div
            class="flex items-baseline justify-between gap-4 border-t border-border-strong pt-3.5"
        >
            <span class="text-sm font-medium text-foreground">
                {{ $t('billing.current_plan.breakdown.total') }}
            </span>
            <span
                class="text-sm font-medium text-foreground tabular-nums"
                data-testid="channel-price-breakdown-total"
            >
                {{ charge.monthly }}
            </span>
        </div>
    </div>
</template>
