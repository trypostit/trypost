<script setup lang="ts">
import { computed } from 'vue';

import AdminEmptyState from '@/components/admin/shared/AdminEmptyState.vue';
import AdminSortableTable from '@/components/admin/shared/AdminSortableTable.vue';
import AdminStatGrid from '@/components/admin/shared/AdminStatGrid.vue';
import AnalyticsSection from '@/components/analytics/workspace/AnalyticsSection.vue';
import PlatformLogo from '@/components/PlatformLogo.vue';
import { getPlatformLabel } from '@/composables/usePlatformLogo';
import date from '@/date';
import { joinFilled } from '@/lib/admin/format';
import { blank, filled } from '@/lib/helpers';
import { formatFullNumber } from '@/lib/utils';
import type { AdminStat, AdminTableColumn } from '@/types/admin/shared';
import type { AdminUserPostsData, ContentKind } from '@/types/admin/users';
import type { PostStatusValue } from '@/types/post-status';

const props = defineProps<{
    data: AdminUserPostsData;
}>();

const STATUS_LABELS: Record<PostStatusValue, string> = {
    published: 'Published',
    failed: 'Failed',
    scheduled: 'Scheduled',
    publishing: 'Publishing',
    pending_approval: 'Needs approval',
    draft: 'Drafts',
};

const CONTENT_LABELS: Record<ContentKind, string> = {
    labels: 'Labels',
    signatures: 'Signatures',
    templates: 'Templates',
    ideas: 'Ideas',
    repurposes: 'Repurposes',
    rss_feeds: 'RSS feeds',
};

const STATUSES: PostStatusValue[] = ['published', 'failed', 'scheduled', 'publishing', 'pending_approval', 'draft'];

const CONTENT_KINDS: ContentKind[] = ['labels', 'signatures', 'templates', 'ideas', 'repurposes', 'rss_feeds'];

const statusStats = computed((): AdminStat[] => [
    { key: 'posts-total', label: 'Posts', value: formatFullNumber(props.data.total) },
    ...STATUSES.map((status) => ({
        key: `posts-${status}`,
        label: STATUS_LABELS[status],
        value: formatFullNumber(props.data.by_status[status]),
    })),
]);

const contentStats = computed((): AdminStat[] =>
    CONTENT_KINDS.map((kind) => ({
        key: `content-${kind}`,
        label: CONTENT_LABELS[kind],
        value: formatFullNumber(props.data.content[kind]),
    })),
);

const NETWORK_COLUMNS: AdminTableColumn[] = [
    { key: 'network', label: 'Network' },
    { key: 'total', label: 'Posts', numeric: true },
    { key: 'published', label: 'Published', numeric: true },
    { key: 'failed', label: 'Failed', numeric: true },
    { key: 'scheduled', label: 'Scheduled', numeric: true },
    { key: 'draft', label: 'Drafts', numeric: true },
];

const NO_PLATFORM = 'none';

const hasChannel = (platform: string): boolean => platform !== NO_PLATFORM;

const networkLabel = (platform: string): string => {
    if (!hasChannel(platform)) {
        return 'No channel';
    }

    return getPlatformLabel(platform);
};

const networkRows = computed(() =>
    props.data.by_network.map((network) => ({
        ...network,
        network: networkLabel(network.platform),
    })),
);

const networkKey = (row: { platform: string }): string => row.platform;


const failures = computed(() =>
    props.data.recent_failures.map((failure) => ({
        ...failure,
        where: joinFilled([failure.channel_name, failure.workspace_name]),
        failedAt: date.formatDateTime(failure.failed_at),
    })),
);
</script>

<template>
    <div class="flex flex-col gap-6" data-testid="admin-user-posts">
        <AnalyticsSection
            title="Posts"
            subtitle="In the workspaces this user is in, by anyone, imported posts left out"
            flush
        >
            <AdminStatGrid :stats="statusStats" />
        </AnalyticsSection>

        <AnalyticsSection title="By network" flush>
            <AdminEmptyState v-if="blank(data.by_network)" variant="section">No posts yet.</AdminEmptyState>
            <AdminSortableTable
                v-else
                :columns="NETWORK_COLUMNS"
                :rows="networkRows"
                :row-key="networkKey"
                default-sort="total"
                test-id="admin-user-posts-networks"
            >
                <template #cell-network="{ row }">
                    <span class="flex items-center gap-2.5">
                        <PlatformLogo
                            v-if="hasChannel(row.platform)"
                            :platform="row.platform"
                            size="xs"
                        />
                        <span class="text-sm font-medium text-foreground">{{
                            row.network
                        }}</span>
                    </span>
                </template>
            </AdminSortableTable>
        </AnalyticsSection>

        <AnalyticsSection title="Latest failures" flush>
            <AdminEmptyState v-if="blank(data.recent_failures)" variant="section">No failed posts.</AdminEmptyState>
            <ul v-else class="divide-y divide-border border-t border-border">
                <li
                    v-for="failure in failures"
                    :key="failure.id"
                    class="flex items-start gap-3 px-4 py-3 sm:px-5"
                >
                    <PlatformLogo
                        v-if="filled(failure.platform)"
                        :platform="failure.platform"
                        size="xs"
                        class="mt-0.5"
                    />
                    <div class="min-w-0 flex-1">
                        <p class="line-clamp-2 text-sm text-foreground">
                            {{ failure.error_message }}
                        </p>
                        <p class="mt-0.5 text-xs text-muted-foreground">
                            {{ failure.where }}
                        </p>
                    </div>
                    <span class="shrink-0 text-xs text-muted-foreground tabular-nums">{{
                        failure.failedAt
                    }}</span>
                </li>
            </ul>
        </AnalyticsSection>

        <AnalyticsSection
            title="Content"
            subtitle="In the workspaces this user is in"
            flush
        >
            <AdminStatGrid :stats="contentStats" />
        </AnalyticsSection>
    </div>
</template>
