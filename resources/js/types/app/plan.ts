import type { BillingInterval } from '@/types/billing';

export interface PlanOption {
    id: string;
    slug: string;
    name: string;
    workspace_limit: number | null;
    included_channels: number;
    bills_extra_channels: boolean;
    has_yearly_price: boolean;
}

export const PRICED_PLAN_SLUGS = ['socials', 'workspaces'] as const;

export type PricedPlanSlug = (typeof PRICED_PLAN_SLUGS)[number];

export const isPricedPlanSlug = (slug: string): slug is PricedPlanSlug =>
    (PRICED_PLAN_SLUGS as readonly string[]).includes(slug);

export const deniedPlanIdsFor = (
    plans: PlanOption[],
    workspaceCount: number,
): string[] =>
    plans
        .filter(
            (plan) =>
                plan.workspace_limit !== null &&
                workspaceCount > plan.workspace_limit,
        )
        .map((plan) => plan.id);

export const PLAN_CHANGE_ACTIONS = ['upgrade', 'downgrade', 'select'] as const;

export type PlanChangeAction = (typeof PLAN_CHANGE_ACTIONS)[number];

export const PLAN_CHANGE_LABELS = {
    upgrade: 'billing.plans.upgrade',
    downgrade: 'billing.plans.downgrade',
    select: 'billing.plans.select',
} as const satisfies Record<
    PlanChangeAction,
    `billing.plans.${PlanChangeAction}`
>;

const workspaceRank = (plan: PlanOption): number =>
    plan.workspace_limit === null
        ? Number.POSITIVE_INFINITY
        : plan.workspace_limit;

export const planChangeAction = (
    current: PlanOption | null | undefined,
    target: PlanOption,
): PlanChangeAction => {
    if (current === null || current === undefined || current.id === target.id) {
        return 'select';
    }

    const from = workspaceRank(current);
    const to = workspaceRank(target);

    if (to > from) {
        return 'upgrade';
    }

    if (to < from) {
        return 'downgrade';
    }

    return 'select';
};

export interface AuthPlan {
    id: string;
    slug: string;
    name: string;
    interval: BillingInterval;
}

export interface Features {
    workspaceLimit: number | null;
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
