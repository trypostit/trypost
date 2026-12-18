import type { WelcomeOptionArt } from '@/lib/welcomeOptions';
import type { BillingInterval } from '@/types/billing';
import type { PlatformValue } from '@/types/platform';
export type SubscriptionStatusFilter = 'all' | 'active' | 'cancelling' | 'past_due' | 'trialing' | 'canceled';

export type OfferState = 'scheduled' | 'live' | 'full' | 'ended';

export interface AdminSubscriptionPlan {
    plan: string;
    name: string;
    interval: BillingInterval | null;
}

export interface AdminSubscriptionOverview {
    previous: { new: number; canceled: number; churn_rate: number; mrr_cents: number };
    changes: Record<'mrr' | 'alive' | 'new' | 'canceled' | 'churn_rate', number | null>;
    now: { alive: number; active: number; past_due: number; trialing: number; cancelling: number };
    period: { new: number; canceled: number; alive_at_start: number; alive_at_end: number; churn_rate: number };
    days: string[];
    alive_by_day: number[];
    new_by_day: number[];
    canceled_by_day: number[];
    net_by_day: number[];
    churn_rate_by_day: number[];
    plans: (AdminSubscriptionPlan & { count: number })[];
    mrr: { cents: number; unpriced: number };
    at_risk: { past_due: number; past_due_cents: number; cancelling: number; cancelling_cents: number };
    offers: { slug: string; redeemed: number; still_subscribed: number }[];
}

export interface AdminSubscriptionChurn {
    summary: { canceled: number; churn_rate: number; average_lifetime_days: number; cancelling: number };
    cancellations: AdminSubscriptionCancellation[];
    lifetimes: { label: string; count: number }[];
    cohorts: { month: string; started: number; alive: number; retention: number }[];
}

export interface AdminSubscription {
    id: string;
    user_id: string | null;
    user_name: string | null;
    user_email: string | null;
    plan: AdminSubscriptionPlan;
    quantity: number;
    /** The status filter it falls in; null for a Stripe status no filter covers (incomplete, unpaid…). */
    state: Exclude<SubscriptionStatusFilter, 'all'> | null;
    stripe_status: string;
    started_at: string | null;
    trial_ends_at: string | null;
    ends_at: string | null;
    offers: string[];
}

export type AdminNetMrr = { cents: number } | { error: string };

export interface AdminOffer {
    id: string;
    slug: string;
    stripe_coupon_id: string | null;
    trial_days: number | null;
    has_trial: boolean;
    starts_at: string | null;
    ends_at: string | null;
    starts_on: string | null;
    ends_on: string | null;
    max_redemptions: number | null;
    allow_promotion_codes: boolean;
    first_subscription_only: boolean;
    show_banner: boolean;
    requires_card: boolean;
    is_default: boolean;
    state: OfferState;
    claimed: number;
    redeemed: number;
    missing_copy: string[];
    can_end: boolean;
    can_delete: boolean;
}

/** The offer form keeps every field as the input holds it: numbers and days as text, empty when unset. */
export interface OfferFormValues {
    stripe_coupon_id: string;
    trial_days: string;
    starts_at: string;
    ends_at: string;
    max_redemptions: string;
    requires_card: boolean;
    first_subscription_only: boolean;
    allow_promotion_codes: boolean;
    show_banner: boolean;
    is_default: boolean;
}

export interface AdminBreakdownRow {
    value: string;
    label: string;
    count: number;
    share: number;
    subscribed: number;
    subscribed_rate: number;
}

export interface AdminSignupTotals {
    signups: number;
    subscribed: number;
    trialing: number;
    subscribed_rate: number;
    new_mrr_cents: number;
    minutes_to_subscribe: number | null;
}

export interface AdminSignupInsights {
    conversion_days: number;
    totals: AdminSignupTotals;
    previous: AdminSignupTotals;
    changes: Record<'signups' | 'subscribed_rate' | 'new_mrr_cents' | 'minutes_to_subscribe', number | null>;
    days: string[];
    signups_by_day: number[];
    subscribed_by_day: number[];
    funnel: AdminFunnelStep[];
    personas: AdminBreakdownRow[];
    previous_software: AdminBreakdownRow[];
    goals: AdminBreakdownRow[];
    referral_sources: AdminBreakdownRow[];
    sign_in_methods: AdminBreakdownRow[];
    answered: { persona: number; previous_software: number; goals: number; referral_source: number };
}

export type AdminSubscriptionCancellation = AdminSubscription & { lifetime_days: number };

export interface AdminFunnelStep {
    key: string;
    label: string;
    count: number;
    /** Percent of the period's signups. */
    share: number;
    /** Percent of the step before that this one does not reach (negative for a gain); null after a step nobody reached. */
    lost: number | null;
}

export type BreakdownArt = WelcomeOptionArt & { platform?: PlatformValue };

export type RevenueKind = 'new' | 'renewal' | 'plan_change' | 'wallet' | 'other';

export interface AdminRevenueTotals {
    gross_cents: number;
    refunds_cents: number;
    net_cents: number;
    fees_cents: number;
    payments: number;
    new_subscriptions: number;
}

export interface AdminRevenueBreakdownRow {
    label: string;
    payments: number;
    cents: number;
}

export interface AdminRevenueCountryRow {
    code: string | null;
    payments: number;
    cents: number;
}

export interface AdminRevenue {
    totals: AdminRevenueTotals;
    changes: Record<keyof AdminRevenueTotals, number | null>;
    days: string[];
    kinds: { key: RevenueKind; label: string; cents_by_day: number[] }[];
    refunds_by_day: number[];
    plans: AdminRevenueBreakdownRow[];
    offers: AdminRevenueBreakdownRow[];
    countries: AdminRevenueCountryRow[];
}
