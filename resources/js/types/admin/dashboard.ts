import type { AdminPublishOutcomes, AdminPublishingDay } from '@/types/admin/posts';
import type { QuotaSource } from '@/types/admin/quotas';
import type { PlatformValue } from '@/types/platform';

export interface AdminDashboard {
    stuck_minutes: number;
    chart_days: number;
    attention: {
        networks: {
            platform: PlatformValue;
            label: string;
            network: PlatformValue;
            failed: number;
            failure_rate: number;
        }[];
        stuck_publishing: number;
        quotas: { source: QuotaSource; label: string; detail: string }[];
    };
    last_24h: AdminPublishOutcomes;
    queue: { scheduled: number; publishing: number; retrying: number; pending_review: number };
    publishing_days: AdminPublishingDay[];
    channels: { total: number; new_last_7d: number; connected: number; to_reconnect: number };
}
