<script setup lang="ts">
import type { ChannelCharge, ChannelPriceTier } from '@/types/app/plan';

type Translate = (key: string, replacements?: Record<string, string>) => string;

defineProps<{
    charge: ChannelCharge;
}>();

const isBilled = (tier: ChannelPriceTier): boolean => tier.channels > 0;

const tierRange = ($t: Translate, tier: ChannelPriceTier): string => {
    if (tier.up_to === null) {
        return $t('billing.current_plan.breakdown.onward', {
            from: String(tier.from),
        });
    }

    return $t('billing.current_plan.breakdown.range', {
        from: String(tier.from),
        to: String(tier.up_to),
    });
};

const tierDetail = ($t: Translate, tier: ChannelPriceTier): string => {
    if (!isBilled(tier)) {
        return $t('billing.current_plan.breakdown.next', { price: tier.price });
    }

    if (tier.flat) {
        return $t('billing.current_plan.breakdown.flat', {
            size: String(tier.up_to),
        });
    }

    return $t('billing.current_plan.breakdown.each', {
        count: String(tier.channels),
        price: tier.price,
    });
};

const rowClass = (tier: ChannelPriceTier): string => {
    if (isBilled(tier)) {
        return 'text-foreground';
    }

    return 'text-muted-foreground';
};
</script>

<template>
    <div class="flex flex-col gap-3" data-testid="channel-price-breakdown">
        <p class="text-sm font-medium text-foreground">
            {{ $t('billing.current_plan.breakdown.title') }}
        </p>
        <div class="overflow-hidden rounded-lg border border-border">
            <ul class="divide-y divide-border text-sm">
                <li
                    v-for="tier in charge.tiers"
                    :key="tier.from"
                    class="flex items-center justify-between gap-4 px-4 py-3"
                    :class="rowClass(tier)"
                    :data-testid="`channel-price-breakdown-tier-${tier.from}`"
                >
                    <div class="flex min-w-0 flex-col gap-0.5">
                        <span>{{ tierRange($t, tier) }}</span>
                        <span class="text-muted-foreground">
                            {{ tierDetail($t, tier) }}
                        </span>
                    </div>
                    <span
                        v-if="isBilled(tier)"
                        class="shrink-0 font-medium tabular-nums"
                    >
                        {{ tier.amount }}
                    </span>
                </li>
            </ul>
            <div
                class="flex items-center justify-between gap-4 border-t border-border bg-muted/40 px-4 py-3 text-sm font-medium text-foreground"
            >
                <span>{{ $t('billing.current_plan.breakdown.total') }}</span>
                <span
                    class="tabular-nums"
                    data-testid="channel-price-breakdown-total"
                >
                    {{ charge.monthly }}
                </span>
            </div>
        </div>
    </div>
</template>
