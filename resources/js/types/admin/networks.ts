import type { AdminPublishOutcomes } from '@/types/admin/posts';
import type { GatedFeatureValue } from '@/types/channel-permission';
import type { PlatformValue } from '@/types/platform';

export interface AdminNetworkHealth {
    platform: PlatformValue;
    label: string;
    channels: { connected: number; token_expired: number; disconnected: number };
    last_24h: AdminPublishOutcomes;
    last_7d: AdminPublishOutcomes;
    last_failure_at: string | null;
}

export interface AdminScopePermission {
    scope: string;
    needed_to_connect: boolean;
    features: GatedFeatureValue[];
}

export interface AdminFeaturePermission {
    feature: GatedFeatureValue;
    enabled: boolean;
    missing: string[];
}

export interface AdminNetworkPermissions {
    platform: PlatformValue;
    label: string;
    scopes: AdminScopePermission[];
    features: AdminFeaturePermission[];
}

export interface AdminChannelGrowth {
    days: string[];
    by_network: Partial<Record<PlatformValue, number[]>>;
    total_by_day: number[];
    new_in_range: number;
    total_now: number;
}

export interface AdminNetworkShare {
    network: PlatformValue;
    label: string;
    count: number;
    share: number;
}

export interface AdminChannelDistribution {
    totals: { channels: number; accounts: number; first: number };
    channels: AdminNetworkShare[];
    accounts: (AdminNetworkShare & { per_account: number })[];
    first: AdminNetworkShare[];
}
