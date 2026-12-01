<script setup lang="ts">
import { computed } from 'vue';

import BarListSection from '@/components/admin/shared/BarListSection.vue';
import StatGrid from '@/components/admin/shared/StatGrid.vue';
import AnalyticsSection from '@/components/analytics/workspace/AnalyticsSection.vue';
import { metricChange } from '@/lib/admin/change';
import { humanize } from '@/lib/admin/format';
import { formatFullNumber } from '@/lib/utils';
import type { AdminStat, BarListRow } from '@/types/admin/shared';
import type { AdminUsageOverview } from '@/types/admin/userInsights';

const props = defineProps<{
    overview: AdminUsageOverview;
    subtitle: string;
}>();

const stats = computed((): AdminStat[] => [
    {
        key: 'usage-active',
        label: 'Active accounts',
        value: formatFullNumber(props.overview.totals.active_accounts),
        hint: 'Sent at least one post',
        change: metricChange(props.overview.changes.active_accounts),
    },
    {
        key: 'usage-posts',
        label: 'Posts sent',
        value: formatFullNumber(props.overview.totals.posts),
        change: metricChange(props.overview.changes.posts),
    },
    {
        key: 'usage-per-account',
        label: 'Posts per active account',
        value: formatFullNumber(props.overview.totals.posts_per_active),
        change: metricChange(props.overview.changes.posts_per_active),
    },
    {
        key: 'usage-channels',
        label: 'Channels per account',
        value: formatFullNumber(props.overview.totals.channels_per_account),
        hint: 'Paying accounts with a channel',
    },
]);

const stageRows = computed((): BarListRow[] =>
    props.overview.lifecycle.stages.map((stage) => ({ ...stage, label: humanize(stage.key) })),
);

const stagesSubtitle = computed(
    (): string => `${formatFullNumber(props.overview.lifecycle.customers)} accounts with access, by their channels and last post`,
);
</script>

<template>
    <div class="flex flex-col gap-6" data-testid="admin-user-insights-overview">
        <AnalyticsSection title="Usage" :subtitle="subtitle" flush>
            <StatGrid :stats="stats" />
        </AnalyticsSection>

        <BarListSection
            title="Customers by stage"
            :subtitle="stagesSubtitle"
            :rows="stageRows"
            empty="Nobody has access now."
            test-id="admin-user-insights-lifecycle"
        />

        <div class="grid items-start gap-6 lg:grid-cols-2">
            <BarListSection
                title="Channels per account"
                subtitle="Paying accounts with a channel"
                :rows="overview.channel_buckets"
                test-id="admin-user-insights-channel-buckets"
            />
            <BarListSection
                title="Posts per account"
                subtitle="Accounts that sent a post in the period"
                :rows="overview.post_buckets"
                test-id="admin-user-insights-post-buckets"
            />
        </div>
    </div>
</template>
