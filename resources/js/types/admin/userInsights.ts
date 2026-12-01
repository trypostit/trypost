import type { BarListRow } from '@/types/admin/shared';

export type ChurnSignal =
    | 'cancelling'
    | 'past_due'
    | 'dormant'
    | 'at_risk'
    | 'never_posted'
    | 'no_channels'
    | 'channels_broken'
    | 'posting_dropped'
    | 'failing';

export type RiskLevel = 'high' | 'medium' | 'low';

/** Mirrors `App\\Enums\\Account\\LifecycleStage`. */
export type LifecycleStage = 'churned' | 'signed_up' | 'onboarding' | 'connected' | 'active' | 'at_risk' | 'dormant';

export type UserInsightsTab = 'overview' | 'top' | 'churn';

export interface AdminAccountRow {
    account_id: string;
    user_id: string | null;
    name: string | null;
    email: string | null;
    plan: string | null;
}

export interface AdminUsageOverview {
    totals: {
        active_accounts: number;
        posts: number;
        posts_per_active: number;
        channels_per_account: number;
    };
    changes: Record<'active_accounts' | 'posts' | 'posts_per_active', number | null>;
    lifecycle: { customers: number; stages: { key: LifecycleStage; count: number; share: number }[] };
    channel_buckets: BarListRow[];
    post_buckets: BarListRow[];
}

export type AdminTopAccount = AdminAccountRow & {
    posts: number;
    automated: number;
    channels: number;
    failed: number;
};

export type AdminAccountAtRisk = AdminAccountRow & {
    mrr_cents: number;
    posts: number;
    previous_posts: number;
    stage: LifecycleStage;
    last_posted_at: string | null;
    signals: ChurnSignal[];
    level: RiskLevel;
};

export interface AdminChurnRisk {
    base: number;
    active: number;
    active_share: number;
    at_risk: number;
    at_risk_share: number;
    mrr_at_risk_cents: number;
    levels: Record<RiskLevel, number>;
    signals: { signal: ChurnSignal; count: number; share: number }[];
    accounts: AdminAccountAtRisk[];
}
