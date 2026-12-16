<script setup lang="ts">
import { computed, ref } from 'vue';

import OfferBadges from '@/components/admin/billing/OfferBadges.vue';
import BarListSection from '@/components/admin/shared/BarListSection.vue';
import CustomerCell from '@/components/admin/shared/CustomerCell.vue';
import EmptyMessage from '@/components/admin/shared/EmptyMessage.vue';
import StatGrid from '@/components/admin/shared/StatGrid.vue';
import AnalyticsSection from '@/components/analytics/workspace/AnalyticsSection.vue';
import { Button } from '@/components/ui/button';
import {
    Table,
    TableBody,
    TableCell,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import date from '@/date';
import dayjs from '@/dayjs';
import { countLabel } from '@/lib/admin/format';
import { subscriptionPlanLabel } from '@/lib/admin/subscriptions';
import { billingUrl } from '@/lib/admin/users';
import { filled, transform } from '@/lib/helpers';
import { formatFullNumber, formatPercent } from '@/lib/utils';
import type { AdminSubscriptionCancellation, AdminSubscriptionChurn } from '@/types/admin/billing';
import type { AdminStat, BarListRow } from '@/types/admin/shared';

const props = defineProps<{
    churn: AdminSubscriptionChurn;
    subtitle: string;
}>();

const COLLAPSED_ROWS = 8;
const HEALTHY_RETENTION = 50;
const WEAK_RETENTION = 25;

const hasCancellations = computed(() => filled(props.churn.cancellations));

const shownRows = ref(COLLAPSED_ROWS);

const visibleCancellations = computed(() => props.churn.cancellations.slice(0, shownRows.value));

const hasMore = computed((): boolean => props.churn.cancellations.length > shownRows.value);

const showAll = (): void => {
    shownRows.value = props.churn.cancellations.length;
};

const showAllLabel = computed((): string => `Show all ${formatFullNumber(props.churn.cancellations.length)}`);

const summary = computed((): AdminStat[] => [
    {
        key: 'churn-canceled',
        label: 'Canceled',
        value: formatFullNumber(props.churn.summary.canceled),
    },
    {
        key: 'churn-rate',
        label: 'Churn',
        value: formatPercent(props.churn.summary.churn_rate, 1),
        hint: 'Of the subscriptions alive at the start',
    },
    {
        key: 'churn-lifetime',
        label: 'Average lifetime',
        value: countLabel(props.churn.summary.average_lifetime_days, 'day', 'days'),
        hint: 'Of those canceled in the period',
    },
    {
        key: 'churn-cancelling',
        label: 'Cancelling now',
        value: formatFullNumber(props.churn.summary.cancelling),
        hint: 'Leave at their period end',
    },
]);

const lifetimeRows = computed((): BarListRow[] =>
    props.churn.lifetimes.map((lifetime) => ({
        key: lifetime.label,
        label: lifetime.label,
        count: lifetime.count,
        barClass: 'bg-destructive/70',
    })),
);

const lasted = (cancellation: AdminSubscriptionCancellation): string => countLabel(cancellation.lifetime_days, 'day', 'days');

const customerUrl = (cancellation: AdminSubscriptionCancellation): string | null => transform(cancellation.user_id, billingUrl);

const cohortMonth = (month: string): string => {
    const start = dayjs(`${month}-01`);

    return date.formatMonthYear(start.month() + 1, start.year());
};

const retentionClass = (retention: number): string => {
    if (retention >= HEALTHY_RETENTION) {
        return 'bg-success';
    }

    if (retention >= WEAK_RETENTION) {
        return 'bg-warning';
    }

    return 'bg-destructive';
};

const cohortRows = computed((): BarListRow[] =>
    props.churn.cohorts.map((cohort) => ({
        key: cohort.month,
        label: cohortMonth(cohort.month),
        count: cohort.alive,
        hint: `${formatFullNumber(cohort.alive)} of ${formatFullNumber(cohort.started)}`,
        share: cohort.retention,
        barPercent: cohort.retention,
        barClass: retentionClass(cohort.retention),
    })),
);
</script>

<template>
    <div class="flex flex-col gap-6" data-testid="admin-subscriptions-churn">
        <AnalyticsSection title="Churn" :subtitle="subtitle" flush>
            <StatGrid :stats="summary" />
        </AnalyticsSection>

        <div class="grid gap-6 lg:grid-cols-2">
            <BarListSection
                title="How long canceled subscriptions lasted"
                subtitle="Subscriptions that ended in the period"
                :rows="lifetimeRows"
                label-class="w-32"
                empty="No subscription ended in this period."
                test-id="admin-subscriptions-lifetimes"
            />

            <BarListSection
                title="Retention by start month"
                subtitle="Accounts still paying and not cancelling, by the month they first subscribed"
                :rows="cohortRows"
                label-class="w-24"
                empty="Nobody subscribed yet."
                test-id="admin-subscriptions-cohorts"
            >
                <template #value="{ row }">
                    <span class="w-14 shrink-0 text-right text-sm font-medium text-foreground tabular-nums">{{
                        formatPercent(row.share, 1)
                    }}</span>
                </template>
            </BarListSection>
        </div>

        <AnalyticsSection title="Canceled in the period" :subtitle="subtitle" flush>
            <EmptyMessage v-if="!hasCancellations" variant="section">Nobody canceled in this period.</EmptyMessage>
            <div v-else class="overflow-x-auto border-t border-border">
                <Table data-testid="admin-subscriptions-canceled">
                    <TableHeader>
                        <TableRow class="hover:bg-transparent">
                            <TableHead class="h-9 border-r-0 px-4 text-xs sm:px-5">Customer</TableHead>
                            <TableHead class="h-9 border-r-0 px-4 text-xs">Plan</TableHead>
                            <TableHead class="h-9 border-r-0 px-4 text-xs">Offer</TableHead>
                            <TableHead class="h-9 border-r-0 px-4 text-right text-xs">Lasted</TableHead>
                            <TableHead class="h-9 border-r-0 px-4 text-right text-xs sm:px-5">Ended</TableHead>
                        </TableRow>
                    </TableHeader>
                    <TableBody>
                        <TableRow
                            v-for="cancellation in visibleCancellations"
                            :key="cancellation.id"
                            class="last:border-b-0"
                        >
                            <TableCell class="max-w-56 border-r-0 px-4 py-2 sm:px-5">
                                <CustomerCell
                                    :name="cancellation.user_name"
                                    :href="customerUrl(cancellation)"
                                    :detail="cancellation.user_email"
                                />
                            </TableCell>
                            <TableCell class="border-r-0 px-4 py-2 text-sm whitespace-nowrap text-muted-foreground">
                                {{ subscriptionPlanLabel(cancellation.plan) }}
                            </TableCell>
                            <TableCell class="border-r-0 px-4 py-2">
                                <OfferBadges :offers="cancellation.offers" />
                            </TableCell>
                            <TableCell class="border-r-0 px-4 py-2 text-right text-sm whitespace-nowrap text-foreground tabular-nums">
                                {{ lasted(cancellation) }}
                            </TableCell>
                            <TableCell class="border-r-0 px-4 py-2 text-right text-sm whitespace-nowrap text-muted-foreground sm:px-5">
                                {{ date.formatDate(cancellation.ends_at) }}
                            </TableCell>
                        </TableRow>
                    </TableBody>
                </Table>
                <div v-if="hasMore" class="border-t border-border px-4 py-2 text-center sm:px-5">
                    <Button variant="ghost" size="sm" data-testid="admin-subscriptions-canceled-all" @click="showAll">
                        {{ showAllLabel }}
                    </Button>
                </div>
            </div>
        </AnalyticsSection>
    </div>
</template>
