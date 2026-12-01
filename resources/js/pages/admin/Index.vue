<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    IconCalendarX,
    IconCircleCheckFilled,
    IconClockExclamation,
    IconGauge,
    IconPlugConnectedX,
    IconServerBolt,
} from '@tabler/icons-vue';
import { computed } from 'vue';

import AttentionRow from '@/components/admin/dashboard/AttentionRow.vue';
import SectionHeaderLink from '@/components/admin/dashboard/SectionHeaderLink.vue';
import PostsPerDayChart from '@/components/admin/shared/PostsPerDayChart.vue';
import StatGrid from '@/components/admin/shared/StatGrid.vue';
import AnalyticsSection from '@/components/analytics/workspace/AnalyticsSection.vue';
import PlatformLogo from '@/components/PlatformLogo.vue';
import AdminLayout from '@/layouts/AdminLayout.vue';
import { countLabel } from '@/lib/admin/format';
import { publishingStats } from '@/lib/admin/publishing';
import { filled } from '@/lib/helpers';
import { formatFullNumber, formatPercent } from '@/lib/utils';
import { index as networksIndex } from '@/routes/admin/networks';
import { index as postsIndex } from '@/routes/admin/posts';
import { index as failedIndex } from '@/routes/admin/posts/failed';
import { index as quotasIndex } from '@/routes/admin/quotas';
import type { AdminDashboard } from '@/types/admin/dashboard';
import type { AdminStat } from '@/types/admin/shared';

type FailingNetwork = AdminDashboard['attention']['networks'][number];
type LostChannels = AdminDashboard['attention']['lost_channels'][number];
type QuotaAlert = AdminDashboard['attention']['quotas'][number];

const props = defineProps<{
    dashboard: AdminDashboard;
}>();

const attention = computed(() => props.dashboard.attention);

const chartSubtitle = computed((): string => `Last ${props.dashboard.chart_days} days`);

const hasOverduePosts = computed(() => attention.value.overdue_posts > 0);
const hasStuckPosts = computed(() => attention.value.stuck_posts > 0);
const hasFailedJobs = computed(() => attention.value.failed_jobs > 0);
const hasPostsOnLostChannels = computed(() => attention.value.posts_on_lost_channels.posts > 0);

const attentionSignals = computed((): boolean[] => [
    filled(attention.value.networks),
    filled(attention.value.lost_channels),
    filled(attention.value.quotas),
    hasOverduePosts.value,
    hasStuckPosts.value,
    hasFailedJobs.value,
    hasPostsOnLostChannels.value,
]);

const needsAttention = computed((): boolean => {
    if (attentionSignals.value.includes(true)) {
        return true;
    }

    return false;
});

const overdueLabel = computed(
    (): string =>
        `${countLabel(attention.value.overdue_posts, 'scheduled post', 'scheduled posts')} more than ${props.dashboard.overdue_minutes} minutes late`,
);

const stuckLabel = computed(
    (): string => `${countLabel(attention.value.stuck_posts, 'post', 'posts')} stuck publishing or retrying`,
);

const stuckDetail = computed(
    (): string => `Publishing for over ${props.dashboard.stuck_minutes} minutes, or a retry long past due`,
);

const failedJobsLabel = computed(
    (): string => `${countLabel(attention.value.failed_jobs, 'job', 'jobs')} failed in 24h`,
);

const networkDetail = (network: FailingNetwork): string =>
    `${formatFullNumber(network.failed)} failed on our side in 24h · ${formatPercent(network.failure_rate, 1)} of its posts`;

const failedPostsUrl = (network: FailingNetwork): string =>
    failedIndex.url({ query: { networks: [network.network] } });

const lostChannelsLabel = (channels: LostChannels): string =>
    `${channels.label}: ${countLabel(channels.count, 'channel', 'channels')} lost their connection in 24h`;

const postsOnLostChannelsLabel = computed(
    (): string =>
        `${countLabel(attention.value.posts_on_lost_channels.posts, 'scheduled post', 'scheduled posts')} on disconnected channels`,
);

const postsOnLostChannelsDetail = computed(
    (): string =>
        `Due in the next 24 hours, in ${countLabel(attention.value.posts_on_lost_channels.workspaces, 'workspace', 'workspaces')}`,
);

const quotaUrl = (alert: QuotaAlert): string =>
    quotasIndex.url({ query: { tab: alert.source } });

const last24hStats = computed((): AdminStat[] => publishingStats(props.dashboard.last_24h));
</script>

<template>
    <Head title="Admin" />

    <AdminLayout
        title="Dashboard"
        description="How TryPost is doing right now."
    >
        <div class="flex flex-col gap-6" data-testid="admin-dashboard">
            <AnalyticsSection title="Needs attention" flush>
                <p
                    v-if="!needsAttention"
                    class="flex items-center gap-2 border-t border-border px-4 py-4 text-sm text-foreground sm:px-5"
                    data-testid="admin-attention-clear"
                >
                    <IconCircleCheckFilled class="size-5 text-success-text" />
                    Nothing needs attention right now.
                </p>
                <ul v-else class="divide-y divide-border border-t border-border">
                    <AttentionRow
                        v-if="hasOverduePosts"
                        :title="overdueLabel"
                        detail="The scheduler or the queue may be down."
                        tone="danger"
                        :warning-icon="IconCalendarX"
                        :href="dashboard.horizon.dashboard"
                        action-label="Horizon"
                        external
                        test-id="admin-attention-overdue"
                    />
                    <AttentionRow
                        v-if="hasStuckPosts"
                        :title="stuckLabel"
                        :detail="stuckDetail"
                        :warning-icon="IconClockExclamation"
                        :href="dashboard.horizon.dashboard"
                        action-label="Horizon"
                        external
                        test-id="admin-attention-stuck"
                    />
                    <AttentionRow
                        v-if="hasFailedJobs"
                        :title="failedJobsLabel"
                        detail="Jobs that ran out of tries."
                        :warning-icon="IconServerBolt"
                        :href="dashboard.horizon.failed"
                        action-label="Failed jobs"
                        external
                        test-id="admin-attention-failed-jobs"
                    />
                    <AttentionRow
                        v-for="network in attention.networks"
                        :key="network.platform"
                        :title="network.label"
                        :detail="networkDetail(network)"
                        tone="danger"
                        :href="failedPostsUrl(network)"
                        action-label="Failed posts"
                        :test-id="`admin-attention-network-${network.platform}`"
                    >
                        <template #icon>
                            <PlatformLogo :platform="network.platform" size="xs" />
                        </template>
                    </AttentionRow>
                    <AttentionRow
                        v-for="channels in attention.lost_channels"
                        :key="channels.network"
                        :title="lostChannelsLabel(channels)"
                        detail="A revoked app or a network change can disconnect many channels at once."
                        :href="networksIndex.url()"
                        action-label="Networks"
                        :test-id="`admin-attention-lost-${channels.network}`"
                    >
                        <template #icon>
                            <PlatformLogo :platform="channels.network" size="xs" />
                        </template>
                    </AttentionRow>
                    <AttentionRow
                        v-if="hasPostsOnLostChannels"
                        :title="postsOnLostChannelsLabel"
                        :detail="postsOnLostChannelsDetail"
                        :warning-icon="IconPlugConnectedX"
                        :href="networksIndex.url()"
                        action-label="Networks"
                        test-id="admin-attention-posts-on-lost-channels"
                    />
                    <AttentionRow
                        v-for="alert in attention.quotas"
                        :key="`${alert.source}-${alert.label}`"
                        :title="alert.label"
                        :detail="alert.detail"
                        :href="quotaUrl(alert)"
                        action-label="Quotas"
                        :warning-icon="IconGauge"
                        :test-id="`admin-attention-quota-${alert.source}`"
                    />
                </ul>
            </AnalyticsSection>

            <AnalyticsSection title="Last 24 hours" flush>
                <template #actions>
                    <SectionHeaderLink :href="postsIndex.url()" label="Publishing" />
                </template>
                <StatGrid :stats="last24hStats" />
            </AnalyticsSection>

            <AnalyticsSection title="Posts per day" :subtitle="chartSubtitle">
                <PostsPerDayChart :days="dashboard.publishing_days" />
            </AnalyticsSection>
        </div>
    </AdminLayout>
</template>
