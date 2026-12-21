import type {
    DefaultPostAction,
    Theme,
    TimeFormat,
    WeekStart,
} from '@/preferences';
import type { MediaSourceOption } from '@/types';
import type { LifecycleStage } from '@/types/admin/shared';
import type { ChurnSignal, RiskLevel } from '@/types/admin/userInsights';
import type { PaymentMethod, SubscriptionDiscount } from '@/types/billing';
import type { ChangelogReaction } from '@/types/changelog';
import type { GatedFeatureValue } from '@/types/channel-permission';
import type { PostStatusValue } from '@/types/post-status';
import type { ActiveSession } from '@/types/session';
import type { SocialAccountStatusValue } from '@/types/social-account-status';
import type { WebhookStatusValue } from '@/types/webhook-status';

/** Mirrors `App\Enums\Admin\UserStatusFilter`. */
export type UserStatusFilter = 'all' | 'active' | 'blocked';

/** Mirrors `App\Enums\Admin\UserPlanFilter`. */
export type UserPlanFilter =
    | 'any'
    | 'with_plan'
    | 'no_plan'
    | 'must_review_channels';

export interface AdminUser {
    id: string;
    name: string;
    email: string;
    photo_url: string | null;
    email_verified: boolean;
    can_access_admin: boolean;
    is_owner: boolean;
    plan: string | null;
    has_app_access: boolean;
    workspaces_count?: number;
    blocked_at: string | null;
    blocked_reason: string | null;
    created_at: string;
}

/** Mirrors `App\Enums\Admin\ActionType`. */
export type AdminActionEvent =
    | 'user.blocked'
    | 'user.unblocked'
    | 'impersonation.started'
    | 'impersonation.stopped';

export interface AdminActivity {
    id: string;
    event: AdminActionEvent;
    causer_name: string | null;
    reason: string | null;
    created_at: string | null;
}

export interface AdminUserProfileData {
    overview: AdminUserOverview;
    workspaces?: AdminUserWorkspacesData;
    posts?: AdminUserPostsData;
    integrations?: AdminUserIntegrationsData;
    billing?: AdminUserBillingData;
    activity?: AdminUserActivityData;
}

export type SignInMethod = 'google' | 'github' | 'email';

export interface AdminUserOverview {
    sign_in: {
        methods: SignInMethod[];
        email_verified_at: string | null;
    };
    signup: { at: string; ip: string | null };
    last_seen: {
        at: string | null;
        ip: string | null;
        user_agent: string | null;
    };
    welcome: {
        persona: string | null;
        goals: string[];
        previous_software: string | null;
        referral_source: string | null;
    };
    attribution: Record<string, string>;
    preferences: {
        locale: string | null;
        timezone: string | null;
        theme: Theme | null;
        time_format: TimeFormat | null;
        week_starts_on: WeekStart | null;
        default_post_action: DefaultPostAction | null;
    };
    /** Null for a user without an account. */
    health: AdminUserHealth | null;
    lifecycle: {
        activated_at: string | null;
        first_paid_at: string | null;
        onboarding_completed_at: string | null;
    };
    links: { stripe_id: string | null };
}

export interface AdminUserChannel {
    id: string;
    platform: string;
    name: string | null;
    profile_url: string | null;
    followers: number | null;
    status: SocialAccountStatusValue;
    last_verified_at: string | null;
    missing_permissions: GatedFeatureValue[];
}

export interface AdminUserWorkspaceDetail {
    id: string;
    name: string;
    is_owner: boolean;
    is_admin: boolean;
    requires_approval: boolean;
    created_at: string;
    members: { id: string; name: string; email: string; is_owner: boolean }[];
    channels: AdminUserChannel[];
    channels_by_network: Record<string, number>;
}

export interface AdminUserWorkspacesData {
    workspaces: AdminUserWorkspaceDetail[];
    channels_total: number;
    channels_by_network: Record<string, number>;
    pending_invites: {
        id: string;
        email: string;
        is_admin: boolean;
    }[];
}

/** Mirrors the `content` counts of `BuildPosts`. */
export type ContentKind = 'labels' | 'signatures' | 'templates' | 'ideas' | 'repurposes' | 'rss_feeds';

export interface AdminUserPostsData {
    total: number;
    by_status: Record<PostStatusValue, number>;
    by_network: ({ platform: string; total: number } & Record<PostStatusValue, number>)[];
    recent_failures: {
        id: string;
        platform: string | null;
        channel_name: string | null;
        workspace_name: string | null;
        error_message: string | null;
        failed_at: string | null;
    }[];
    content: Record<ContentKind, number>;
}

export interface AdminUserIntegrationsData {
    api_keys: {
        id: string;
        name: string | null;
        workspace_name: string | null;
        revoked: boolean;
        created_at: string | null;
        last_used_at: string | null;
    }[];
    mcp_apps: {
        id: string;
        client: string | null;
        workspace_name: string;
        last_used_at: string | null;
    }[];
    webhooks: {
        id: string;
        host: string;
        events_count: number;
        status: WebhookStatusValue;
        workspace_name: string | null;
        consecutive_failures: number;
    }[];
    media_sources: {
        id: string;
        source: MediaSourceOption['source'];
        label: string;
        connected_at: string | null;
    }[];
}

export interface AdminInvoice {
    id: string;
    date: string;
    total: string;
    status: string;
    invoice_pdf: string | null;
}

export interface AdminAccountBilling {
    account: {
        stripe_id: string | null;
        has_app_access: boolean;
        generic_trial_ends_at: string | null;
    };
    plan: string | null;
    channels: {
        connected: number;
        included: number;
        billed: number | null;
        bills_extra: boolean;
        must_review: boolean;
    };
    subscription: {
        state: string;
        interval: string | null;
        started_at: string | null;
        trial_ends_at: string | null;
        cancels_at: string | null;
        ended_at: string | null;
    } | null;
    offers: {
        slug: string;
        redeemed_at: string | null;
    }[];
    stripe: {
        cards: PaymentMethod[];
        discount: (SubscriptionDiscount & { name: string | null; promotion_code: string | null }) | null;
        used_discounts: {
            name: string | null;
            amount_off: string;
            invoice_date: string;
        }[];
        invoices: AdminInvoice[];
        error: string | null;
    } | null;
    wallet: AdminWallet | null;
}

export interface AdminWallet {
    balance: string;
    auto_top_up: string;
    ledger_mismatch: {
        ledger_sum: string | null;
        difference: string | null;
        failed_checks: string;
    } | null;
    transactions: AdminWalletTransaction[];
}

export interface AdminWalletTransaction {
    id: string;
    label: string;
    amount: string;
    balance_after: string;
    reason: string | null;
    actor: string | null;
    created_at: string;
}

export type AdminUserBillingData = AdminAccountBilling | { account: null };

export interface AdminUserActivityData {
    history: AdminActivity[];
    sessions: ActiveSession[];
    changelog: {
        opened: number;
        liked: number;
        disliked: number;
        entries: AdminChangelogView[];
    };
}

export interface AdminChangelogView {
    id: string;
    slug: string;
    title: string;
    cover_url: string | null;
    viewed_at: string | null;
    reaction: ChangelogReaction | null;
}

export interface AdminUserHealth {
    stage: LifecycleStage;
    last_published_at: string | null;
    posts: {
        sent: number;
        change: number | null;
        automated: number;
        failed: number;
        failure_rate: number;
    };
    channels: { total: number; disconnected: number };
    /** Null for an account that pays nothing now. */
    risk: { signals: ChurnSignal[]; level: RiskLevel | null; mrr_cents: number } | null;
}
