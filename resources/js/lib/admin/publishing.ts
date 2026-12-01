import { formatFullNumber, formatPercent } from '@/lib/utils';
import type { AdminPublishOutcomes, PostCreatedVia } from '@/types/admin/posts';
import type { AdminStat } from '@/types/admin/shared';
import type { TableColumn } from '@/types/table';

const CREATED_VIA_LABELS: Record<PostCreatedVia, string> = {
    web: 'Web app',
    api: 'REST API',
    mcp: 'AI apps (MCP)',
    repurpose: 'Repurpose',
};

export const createdViaLabel = (createdVia: PostCreatedVia): string => CREATED_VIA_LABELS[createdVia];

export const publishingStats = (counts: AdminPublishOutcomes): AdminStat[] => [
    { key: 'published', label: 'Published', value: formatFullNumber(counts.published) },
    { key: 'failed', label: 'Failed', value: formatFullNumber(counts.failed) },
    { key: 'failure-rate', label: 'Failure rate', value: formatPercent(counts.failure_rate, 1) },
];

export const PUBLISHING_COUNT_COLUMNS: TableColumn[] = [
    { key: 'published', label: 'Published', numeric: true },
    { key: 'failed', label: 'Failed', numeric: true },
    { key: 'failure_rate', label: 'Failure rate', numeric: true },
];

export const failureRateClass = (rate: number, alarmingRate: number): string => {
    if (rate >= alarmingRate) {
        return 'text-destructive';
    }

    return 'text-foreground';
};
