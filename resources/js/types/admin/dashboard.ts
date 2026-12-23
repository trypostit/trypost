import type { AdminPublishOutcomes, AdminPublishingChart } from '@/types/admin/posts';
import type { QuotaSource } from '@/types/admin/quotas';
import type { PlatformValue } from '@/types/platform';

export interface AdminDashboard {
    stuck_minutes: number;
    overdue_minutes: number;
    chart_days: number;
    horizon: { dashboard: string; failed: string };
    attention: {
        overdue_posts: number;
        stuck_posts: number;
        failed_jobs: number;
        networks: {
            platform: PlatformValue;
            label: string;
            network: PlatformValue;
            failed: number;
            failure_rate: number;
        }[];
        lost_channels: { network: PlatformValue; label: string; count: number }[];
        posts_on_lost_channels: { posts: number; workspaces: number };
        quotas: { source: QuotaSource; label: string; detail: string }[];
    };
    last_24h: AdminPublishOutcomes;
    publishing_chart: AdminPublishingChart;
}
