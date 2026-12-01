<script setup lang="ts">
import { computed } from 'vue';

import ChurnSignalChip from '@/components/admin/shared/ChurnSignalChip.vue';
import RiskLevelLabel from '@/components/admin/shared/RiskLevelLabel.vue';
import StatGrid from '@/components/admin/shared/StatGrid.vue';
import AnalyticsSection from '@/components/analytics/workspace/AnalyticsSection.vue';
import date from '@/date';
import { metricChange } from '@/lib/admin/change';
import { humanize } from '@/lib/admin/format';
import { formatMoneyRounded } from '@/lib/admin/money';
import { filled } from '@/lib/helpers';
import { formatFullNumber, formatPercent } from '@/lib/utils';
import type { AdminStat } from '@/types/admin/shared';
import type { AdminUserHealth } from '@/types/admin/users';

const props = defineProps<{
    health: AdminUserHealth;
}>();

const lastPost = computed((): string => {
    if (filled(props.health.last_posted_at)) {
        return date.diffForHumans(props.health.last_posted_at);
    }

    return 'Never';
});

const activityStats = computed((): AdminStat[] => [
    {
        key: 'health-last-post',
        label: 'Last post',
        value: lastPost.value,
        hint: humanize(props.health.stage),
    },
    {
        key: 'health-posts',
        label: 'Posts in 30 days',
        value: formatFullNumber(props.health.posts.sent),
        hint: `${formatFullNumber(props.health.posts.automated)} via API or MCP`,
        change: metricChange(props.health.posts.change),
    },
    {
        key: 'health-failure-rate',
        label: 'Failure rate',
        value: formatPercent(props.health.posts.failure_rate, 1),
        hint: `${formatFullNumber(props.health.posts.failed)} failed in 30 days`,
    },
    {
        key: 'health-channels',
        label: 'Channels',
        value: formatFullNumber(props.health.channels.total),
        hint: `${formatFullNumber(props.health.channels.broken)} need reconnecting`,
    },
]);

const stats = computed((): AdminStat[] => {
    if (!filled(props.health.risk)) {
        return activityStats.value;
    }

    return [
        ...activityStats.value,
        { key: 'health-mrr', label: 'MRR', value: formatMoneyRounded(props.health.risk.mrr_cents), hint: 'At list price' },
    ];
});
</script>

<template>
    <AnalyticsSection title="Health" subtitle="Posts in the last 30 days, against the 30 before" flush data-testid="admin-user-health">
        <StatGrid :stats="stats" />
        <div
            v-if="filled(health.risk)"
            class="flex flex-wrap items-center gap-x-3 gap-y-2 border-t border-border px-4 py-3 sm:px-5"
            data-testid="admin-user-health-risk"
        >
            <span class="text-sm text-muted-foreground">Churn risk</span>
            <template v-if="filled(health.risk.level)">
                <RiskLevelLabel :level="health.risk.level" />
                <span class="flex flex-wrap gap-1">
                    <ChurnSignalChip v-for="signal in health.risk.signals" :key="signal" :signal="signal" />
                </span>
            </template>
            <span v-else class="text-sm text-foreground">No signal</span>
        </div>
    </AnalyticsSection>
</template>
