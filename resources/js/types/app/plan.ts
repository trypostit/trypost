import type { BillingInterval } from '@/types/billing';

export interface PlanOption {
    id: string;
    slug: string;
    name: string;
    included_channels: number;
    bills_extra_channels: boolean;
    has_yearly_price: boolean;
}

export const PRICED_PLAN_SLUGS = ['socials', 'workspaces'] as const;

export type PricedPlanSlug = (typeof PRICED_PLAN_SLUGS)[number];

export const isPricedPlanSlug = (slug: string): slug is PricedPlanSlug =>
    (PRICED_PLAN_SLUGS as readonly string[]).includes(slug);

export interface AuthPlan {
    id: string;
    slug: string;
    name: string;
    interval: BillingInterval;
}

export interface PendingChannelCharge {
    channels: number;
    included: number;
}

export interface ChannelCharge {
    due_now: string;
    monthly: string;
    tiers: ChannelPriceTier[];
}

export interface ChannelPriceTier {
    from: number;
    up_to: number | null;
    price: string;
    flat: boolean;
    channels: number;
    amount: string | null;
    unit_price: string | null;
}

export interface ChannelConnectCheck {
    allowed: boolean;
    can_move: boolean;
    owner_name: string;
    channels: number;
    included: number;
}
