<script setup lang="ts">
import { IconArrowRight } from '@tabler/icons-vue';

import BarListSection from '@/components/admin/shared/BarListSection.vue';
import ChurnSignalChip from '@/components/admin/shared/ChurnSignalChip.vue';
import CustomerCell from '@/components/admin/shared/CustomerCell.vue';
import EmptyMessage from '@/components/admin/shared/EmptyMessage.vue';
import RiskLevelLabel from '@/components/admin/shared/RiskLevelLabel.vue';
import StatGrid from '@/components/admin/shared/StatGrid.vue';
import AnalyticsSection from '@/components/analytics/workspace/AnalyticsSection.vue';
import { Skeleton } from '@/components/ui/skeleton';
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table';
import { CHURN_SIGNALS } from '@/lib/admin/churnRisk';
import { lastPostLabel } from '@/lib/admin/format';
import { formatMoneyRounded } from '@/lib/admin/money';
import { blank, filled, transform } from '@/lib/helpers';
import { formatFullNumber, formatPercent } from '@/lib/utils';
import { show as userShow } from '@/routes/admin/users';
import type { AdminStat, BarListRow } from '@/types/admin/shared';
import type { AdminAccountAtRisk, AdminChurnRisk } from '@/types/admin/userInsights';

defineProps<{
    /** Undefined until the tab's data loads. */
    churn?: AdminChurnRisk;
}>();

const levelsHint = (churn: AdminChurnRisk): string =>
    `${formatPercent(churn.at_risk_share, 1)} · ${formatFullNumber(churn.levels.high)} high, ${formatFullNumber(churn.levels.medium)} medium`;

const statsOf = (churn: AdminChurnRisk): AdminStat[] => [
    {
        key: 'churn-base',
        label: 'Subscribed accounts',
        value: formatFullNumber(churn.subscribed),
        hint: 'Paying now, past due included',
    },
    {
        key: 'churn-active',
        label: 'Active subscribers',
        value: formatFullNumber(churn.active_subscribers),
        hint: `${formatPercent(churn.active_subscribers_share, 1)} sent a post in the period`,
    },
    {
        key: 'churn-at-risk',
        label: 'At risk',
        value: formatFullNumber(churn.at_risk),
        hint: levelsHint(churn),
    },
    {
        key: 'churn-mrr',
        label: 'MRR at risk',
        value: formatMoneyRounded(churn.mrr_at_risk_cents),
        hint: 'At list price',
    },
];

const signalRowsOf = (churn: AdminChurnRisk): BarListRow[] =>
    churn.signals.map((row) => ({
        key: row.signal,
        label: CHURN_SIGNALS[row.signal].label,
        count: row.count,
        share: row.share,
    }));

const customerUrl = (account: AdminAccountAtRisk): string | null => transform(account.user_id, userShow.url);

const postsClass = (account: AdminAccountAtRisk): string => {
    if (account.posts < account.previous_posts) {
        return 'text-destructive-text';
    }

    return 'text-foreground';
};
</script>

<template>
    <div v-if="filled(churn)" class="flex flex-col gap-6" data-testid="admin-user-insights-churn">
        <AnalyticsSection
            title="Churn risk"
            subtitle="Paying accounts with a sign they may leave · posting is measured in the period, against the period before"
            flush
        >
            <StatGrid :stats="statsOf(churn)" />
        </AnalyticsSection>

        <BarListSection
            title="Why they are at risk"
            subtitle="An account can show several signals"
            :rows="signalRowsOf(churn)"
            empty="Nobody looks at risk."
            test-id="admin-user-insights-signals"
        />

        <AnalyticsSection
            title="Accounts at risk"
            subtitle="Highest risk first, then what they pay · posts are the period before → this period"
            flush
        >
            <EmptyMessage v-if="blank(churn.accounts)" variant="section">Nobody looks at risk.</EmptyMessage>
            <div v-else class="overflow-x-auto border-t border-border">
                <Table data-testid="admin-user-insights-at-risk">
                    <TableHeader>
                        <TableRow class="hover:bg-transparent">
                            <TableHead class="h-10 border-r-0 px-4 sm:px-5">Customer</TableHead>
                            <TableHead class="h-10 border-r-0 px-4">Risk</TableHead>
                            <TableHead class="h-10 border-r-0 px-4">Why</TableHead>
                            <TableHead class="h-10 border-r-0 px-4">Last post</TableHead>
                            <TableHead class="h-10 border-r-0 px-4 text-right">Posts</TableHead>
                            <TableHead class="h-10 border-r-0 px-4 text-right sm:px-5">MRR</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow v-for="account in churn.accounts" :key="account.account_id" class="last:border-b-0">
                            <TableCell class="max-w-56 border-r-0 px-4 py-3 align-top sm:px-5">
                                <CustomerCell :name="account.name" :href="customerUrl(account)" :detail="account.email" />
                            </TableCell>
                            <TableCell class="border-r-0 px-4 py-3 align-top whitespace-nowrap">
                                <RiskLevelLabel :level="account.level" />
                            </TableCell>
                            <TableCell class="border-r-0 px-4 py-3 align-top whitespace-normal">
                                <span class="flex flex-wrap gap-1">
                                    <ChurnSignalChip v-for="signal in account.signals" :key="signal" :signal="signal" />
                                </span>
                            </TableCell>
                            <TableCell class="border-r-0 px-4 py-3 align-top text-sm whitespace-nowrap text-muted-foreground">
                                {{ lastPostLabel(account.last_published_at) }}
                            </TableCell>
                            <TableCell class="border-r-0 px-4 py-3 text-right align-top whitespace-nowrap">
                                <span class="inline-flex items-center gap-1 text-sm tabular-nums">
                                    <span class="text-muted-foreground">{{ formatFullNumber(account.previous_posts) }}</span>
                                    <IconArrowRight class="size-3 text-muted-foreground" aria-hidden="true" />
                                    <span class="font-medium" :class="postsClass(account)">{{ formatFullNumber(account.posts) }}</span>
                                </span>
                            </TableCell>
                            <TableCell class="border-r-0 px-4 py-3 text-right align-top text-sm font-medium whitespace-nowrap text-foreground tabular-nums sm:px-5">
                                {{ formatMoneyRounded(account.mrr_cents) }}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
            </div>
        </AnalyticsSection>
    </div>
    <div v-else class="flex flex-col gap-6" data-testid="admin-user-insights-churn-loading">
        <Skeleton class="h-28 w-full rounded-xl" />
        <Skeleton class="h-72 w-full rounded-xl" />
    </div>
</template>
