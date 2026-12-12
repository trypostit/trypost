<script setup lang="ts">
import { computed } from 'vue';

import CustomerCell from '@/components/admin/shared/CustomerCell.vue';
import EmptyMessage from '@/components/admin/shared/EmptyMessage.vue';
import AnalyticsSection from '@/components/analytics/workspace/AnalyticsSection.vue';
import SortableTable from '@/components/SortableTable.vue';
import { Skeleton } from '@/components/ui/skeleton';
import { joinFilled } from '@/lib/admin/format';
import { filled, transform } from '@/lib/helpers';
import { formatFullNumber } from '@/lib/utils';
import { show as userShow } from '@/routes/admin/users';
import type { AdminTopAccount } from '@/types/admin/userInsights';
import type { SortValue, TableColumn } from '@/types/table';

type Column = 'customer' | 'posts' | 'automated' | 'channels' | 'failed';

const props = defineProps<{
    /** Undefined until the tab's data loads; an empty list means nobody sent a post. */
    accounts?: AdminTopAccount[];
    subtitle: string;
}>();

const COLUMNS: TableColumn<Column>[] = [
    { key: 'customer', label: 'Customer' },
    { key: 'posts', label: 'Posts sent', numeric: true },
    { key: 'automated', label: 'Posts via API and MCP', numeric: true },
    { key: 'channels', label: 'Channels connected', numeric: true },
    { key: 'failed', label: 'Posts failed', numeric: true },
];

const isLoading = computed((): boolean => props.accounts === undefined);

const hasAccounts = computed((): boolean => filled(props.accounts));

const rows = computed((): AdminTopAccount[] => {
    if (filled(props.accounts)) {
        return props.accounts;
    }

    return [];
});

const sectionSubtitle = computed(
    (): string => `${props.subtitle} · posts are counted in the period, connected channels as they are now · click a column to sort`,
);

const rowKey = (account: AdminTopAccount): string => account.account_id;

const sortValue = (account: AdminTopAccount, column: Column): SortValue => {
    if (column === 'customer') {
        return account.name;
    }

    return account[column];
};

const customerUrl = (account: AdminTopAccount): string | null => transform(account.user_id, userShow.url);

const customerDetail = (account: AdminTopAccount): string => joinFilled([account.email, account.plan]);

const failedClass = (account: AdminTopAccount): string => {
    if (account.failed > 0) {
        return 'text-destructive-text';
    }

    return 'text-muted-foreground';
};
</script>

<template>
    <AnalyticsSection title="Top accounts" :subtitle="sectionSubtitle" flush>
        <Skeleton v-if="isLoading" class="m-4 h-80 rounded-xl sm:m-5" data-testid="admin-user-insights-top-loading" />
        <EmptyMessage v-else-if="!hasAccounts" variant="section">Nobody sent a post in this period.</EmptyMessage>
        <SortableTable
            v-else
            :columns="COLUMNS"
            :rows="rows"
            :row-key="rowKey"
            :sort-value="sortValue"
            default-sort="posts"
            test-id="admin-user-insights-top-accounts"
        >
            <template #cell-customer="{ row }">
                <CustomerCell :name="row.name" :href="customerUrl(row)" :detail="customerDetail(row)" class="max-w-72" />
            </template>
            <template #cell-failed="{ row }">
                <span class="text-sm tabular-nums" :class="failedClass(row)">{{ formatFullNumber(row.failed) }}</span>
            </template>
        </SortableTable>
    </AnalyticsSection>
</template>
