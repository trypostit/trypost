export type QuotaSource = 'youtube' | 'x';

export interface AdminYouTubeQuota {
    key: string;
    label: string;
    usage: number;
    daily_limit: number | null;
}

export interface AdminUsageDay {
    date: string;
    usage: number;
}

export interface AdminXUsage {
    project_id: string | null;
    project_usage: number;
    project_cap: number | null;
    cap_reset_day: number | null;
    daily_project_usage: AdminUsageDay[];
    daily_client_app_usage:
        | {
              client_app_id: string | null;
              usage: AdminUsageDay[];
          }[]
        | null;
}

export interface AdminXCredits {
    total_balance: number;
    prepaid_balance: number;
    free_balance: number;
    free_grants: { amount: number; expires_at: string | null }[];
}

export interface AdminXPrices {
    read_micros: number;
    plain_micros: number;
    with_link_micros: number;
}

export interface AdminQuotaUsage {
    youtube: {
        configured: boolean;
        taken_at: string | null;
        since: string | null;
        quotas: AdminYouTubeQuota[];
    };
    x: {
        configured: boolean;
        taken_at: string | null;
        credits: AdminXCredits | null;
        usage: AdminXUsage | null;
        estimate: AdminXCostDay[];
        prices: AdminXPrices;
    };
}

export interface AdminXCostDay {
    date: string;
    reads: number;
    plain: number;
    with_link: number;
    cost_reads_micros: number;
    cost_plain_micros: number;
    cost_with_link_micros: number;
}

export interface AdminXChargeDay {
    date: string;
    charged_micros: number;
    charged_reads_micros: number;
    x_debited_micros: number | null;
    difference_micros: number | null;
    charged: string;
    charged_reads: string;
    x_debited: string | null;
    difference: string | null;
}
