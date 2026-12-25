import { percentOf } from '@/lib/admin/format';
import { filled, isNumber } from '@/lib/helpers';
import { formatPercent, MISSING_VALUE } from '@/lib/utils';
import type { AdminOffer, OfferFormValues } from '@/types/admin/billing';

export const offerConversion = (redeemed: number, claimed: number): string => {
    if (claimed === 0) {
        return MISSING_VALUE;
    }

    return formatPercent(percentOf(redeemed, claimed), 1);
};

const asText = (value: number | null): string => {
    if (isNumber(value)) {
        return String(value);
    }

    return '';
};

export const orEmpty = (value: string | null): string => {
    if (filled(value)) {
        return value;
    }

    return '';
};

export const blankOfferForm = (today: string): OfferFormValues => ({
    stripe_coupon_id: '',
    trial_days: '',
    starts_at: today,
    ends_at: '',
    max_redemptions: '',
    requires_card: true,
    first_subscription_only: false,
    allow_promotion_codes: false,
    show_banner: false,
    is_default: false,
});

export const offerFormValues = (offer: AdminOffer): OfferFormValues => ({
    stripe_coupon_id: orEmpty(offer.stripe_coupon_id),
    trial_days: asText(offer.trial_days),
    starts_at: orEmpty(offer.starts_on),
    ends_at: orEmpty(offer.ends_on),
    max_redemptions: asText(offer.max_redemptions),
    requires_card: offer.requires_card,
    first_subscription_only: offer.first_subscription_only,
    allow_promotion_codes: offer.allow_promotion_codes,
    show_banner: offer.show_banner,
    is_default: offer.is_default,
});
