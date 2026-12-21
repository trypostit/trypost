<script setup lang="ts">
import { computed } from 'vue';

import { tierRange } from '@/lib/app/channelPriceTiers';
import { clamp, filled } from '@/lib/helpers';
import type { ChannelCharge, ChannelPriceTier } from '@/types/app/plan';

type Translate = (key: string, replacements?: Record<string, string>) => string;

const TIER_COLORS = ['bg-foreground', 'bg-foreground/45', 'bg-foreground/20'];

const props = defineProps<{
    charge: ChannelCharge;
}>();

const billedTiers = computed((): ChannelPriceTier[] =>
    props.charge.tiers.filter((tier) => tier.channels > 0),
);

const billedChannels = computed((): number =>
    billedTiers.value.reduce((total, tier) => total + tier.channels, 0),
);

const tierColor = (index: number): string =>
    TIER_COLORS[clamp(index, 0, TIER_COLORS.length - 1)];

const segmentStyle = (tier: ChannelPriceTier): Record<string, string> => ({
    flexGrow: String(tier.channels),
});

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

const barLabel = ($t: Translate): string =>
    $t('billing.current_plan.breakdown.bar_label', {
        count: String(billedChannels.value),
    });
</script>

<template>
    <div
        class="flex flex-col gap-4 border-t border-border bg-muted/40 px-5 py-5 sm:px-6"
        data-testid="channel-price-breakdown"
    >
        <p class="text-sm font-medium text-foreground">
            {{ $t('billing.current_plan.breakdown.title') }}
        </p>

        <div
            class="flex h-2 gap-0.5 overflow-hidden rounded-full"
            role="img"
            :aria-label="barLabel($t)"
        >
            <span
                v-for="(tier, index) in billedTiers"
                :key="tier.from"
                class="h-full first:rounded-l-full last:rounded-r-full"
                :class="tierColor(index)"
                :style="segmentStyle(tier)"
            />
        </div>

        <dl class="flex flex-col gap-2.5 text-sm">
            <div
                v-for="(tier, index) in billedTiers"
                :key="tier.from"
                class="grid grid-cols-[minmax(0,1fr)_auto] items-baseline gap-x-4 sm:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto]"
                :data-testid="`channel-price-breakdown-tier-${tier.from}`"
            >
                <dt class="flex min-w-0 items-center gap-2 text-foreground">
                    <span
                        class="size-2 shrink-0 rounded-full"
                        :class="tierColor(index)"
                        aria-hidden="true"
                    />
                    <span class="truncate">{{ tierRange($t, tier) }}</span>
                </dt>
                <dd
                    class="col-start-1 row-start-2 pl-4 text-muted-foreground tabular-nums sm:col-start-2 sm:row-start-1 sm:pl-0"
                >
                    {{ tierDetail($t, tier) }}
                </dd>
                <dd class="text-right text-foreground tabular-nums">
                    {{ tier.amount }}
                </dd>
            </div>
        </dl>

        <div
            class="flex items-baseline justify-between gap-4 border-t border-border pt-3 text-sm"
        >
            <span class="font-medium text-foreground">
                {{ $t('billing.current_plan.breakdown.total') }}
            </span>
            <span
                class="font-emphasis text-base text-foreground tabular-nums"
                data-testid="channel-price-breakdown-total"
            >
                {{ charge.monthly }}
            </span>
        </div>
    </div>
</template>
