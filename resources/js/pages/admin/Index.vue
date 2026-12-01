<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import {
    IconCircleCheckFilled,
    IconClockExclamation,
    IconGauge,
} from '@tabler/icons-vue';
import { computed } from 'vue';

import AttentionRow from '@/components/admin/dashboard/AttentionRow.vue';
import AdminPublishingBarChart from '@/components/admin/shared/AdminPublishingBarChart.vue';
import AdminSectionLink from '@/components/admin/shared/AdminSectionLink.vue';
import AdminStatGrid from '@/components/admin/shared/AdminStatGrid.vue';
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
type QuotaAlert = AdminDashboard['attention']['quotas'][number];

const props = defineProps<{
    dashboard: AdminDashboard;
}>();

const attention = computed(() => props.dashboard.attention);

const chartSubtitle = computed((): string => `Last ${props.dashboard.chart_days} days`);

const hasStuckPosts = computed(() => attention.value.stuck_publishing > 0);

const needsAttention = computed((): boolean => {
    if (filled(attention.value.networks)) {
        return true;
    }

    if (filled(attention.value.quotas)) {
        return true;
    }

    return hasStuckPosts.value;
});

const networkDetail = (network: FailingNetwork): string =>
    `${formatFullNumber(network.failed)} failed in 24h · ${formatPercent(network.failure_rate, 1)} of its posts`;

const failedPostsUrl = (network: FailingNetwork): string =>
    failedIndex.url({ query: { networks: [network.network] } });

const stuckLabel = computed(
    (): string =>
        `${countLabel(attention.value.stuck_publishing, 'post', 'posts')} stuck publishing for over ${props.dashboard.stuck_minutes} minutes`,
);

const quotaUrl = (alert: QuotaAlert): string =>
    quotasIndex.url({ query: { tab: alert.source } });

const last24hStats = computed((): AdminStat[] => publishingStats(props.dashboard.last_24h));

const queueStats = computed((): AdminStat[] => [
    {
        key: 'queue-scheduled',
        label: 'Scheduled',
        value: formatFullNumber(props.dashboard.queue.scheduled),
    },
    {
        key: 'queue-publishing',
        label: 'Publishing now',
        value: formatFullNumber(props.dashboard.queue.publishing),
    },
    {
        key: 'queue-retrying',
        label: 'Retrying',
        value: formatFullNumber(props.dashboard.queue.retrying),
    },
    {
        key: 'queue-review',
        label: 'In network review',
        value: formatFullNumber(props.dashboard.queue.pending_review),
    },
]);

const channelStats = computed((): AdminStat[] => [
    {
        key: 'channels-total',
        label: 'Channels',
        value: formatFullNumber(props.dashboard.channels.total),
    },
    {
        key: 'channels-week',
        label: 'New in 7 days',
        value: formatFullNumber(props.dashboard.channels.new_last_7d),
    },
    {
        key: 'channels-connected',
        label: 'Connected',
        value: formatFullNumber(props.dashboard.channels.connected),
    },
    {
        key: 'channels-reconnect',
        label: 'Need reconnecting',
        value: formatFullNumber(props.dashboard.channels.to_reconnect),
    },
]);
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
                        v-for="network in attention.networks"
                        :key="network.platform"
                        :title="network.label"
                        :detail="networkDetail(network)"
                        detail-class="text-destructive"
                        :href="failedPostsUrl(network)"
                        action="Failed posts"
                        :test-id="`admin-attention-network-${network.platform}`"
                    >
                        <template #icon>
                            <PlatformLogo :platform="network.platform" size="xs" />
                        </template>
                    </AttentionRow>
                    <AttentionRow
                        v-if="hasStuckPosts"
                        :title="stuckLabel"
                        detail="A queue worker may be down. Check Horizon."
                        test-id="admin-attention-stuck"
                    >
                        <template #icon>
                            <span class="inline-flex size-6 shrink-0 items-center justify-center rounded-md bg-warning/15 text-warning">
                                <IconClockExclamation class="size-4" />
                            </span>
                        </template>
                    </AttentionRow>
                    <AttentionRow
                        v-for="alert in attention.quotas"
                        :key="`${alert.source}-${alert.label}`"
                        :title="alert.label"
                        :detail="alert.detail"
                        :href="quotaUrl(alert)"
                        action="Quotas"
                        :test-id="`admin-attention-quota-${alert.source}`"
                    >
                        <template #icon>
                            <span class="inline-flex size-6 shrink-0 items-center justify-center rounded-md bg-warning/15 text-warning">
                                <IconGauge class="size-4" />
                            </span>
                        </template>
                    </AttentionRow>
                </ul>
            </AnalyticsSection>

            <AnalyticsSection title="Last 24 hours" flush>
                <template #actions>
                    <AdminSectionLink :href="networksIndex.url()" label="Networks" />
                </template>
                <AdminStatGrid :stats="last24hStats" />
            </AnalyticsSection>

            <AnalyticsSection
                title="Publishing queue"
                subtitle="Posts waiting to go out, right now"
                flush
            >
                <AdminStatGrid :stats="queueStats" />
            </AnalyticsSection>

            <AnalyticsSection
                title="Posts per day"
                :subtitle="chartSubtitle"
            >
                <template #actions>
                    <AdminSectionLink :href="postsIndex.url()" label="Publishing" />
                </template>
                <AdminPublishingBarChart :days="dashboard.publishing_days" />
            </AnalyticsSection>

            <AnalyticsSection title="Channels" flush>
                <template #actions>
                    <AdminSectionLink :href="networksIndex.url()" label="Networks" />
                </template>
                <AdminStatGrid :stats="channelStats" />
            </AnalyticsSection>
        </div>
    </AdminLayout>
</template>
