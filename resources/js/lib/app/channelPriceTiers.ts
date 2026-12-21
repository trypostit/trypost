import { blank, filled } from '@/lib/helpers';
import type { ChannelPriceTier } from '@/types/app/plan';

type Translate = (key: string, replacements?: Record<string, string>) => string;

export const tierRange = ($t: Translate, tier: ChannelPriceTier): string => {
    if (blank(tier.up_to)) {
        return $t('billing.channels.dialog.tier_onward', {
            from: String(tier.from),
        });
    }

    return $t('billing.channels.dialog.tier_range', {
        from: String(tier.from),
        to: String(tier.up_to),
    });
};

export const tierIncludes = (
    tier: ChannelPriceTier,
    channels: number,
): boolean => {
    if (channels < tier.from) {
        return false;
    }

    if (filled(tier.up_to)) {
        return channels <= tier.up_to;
    }

    return true;
};
