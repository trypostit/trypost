import { formatFullNumber, formatPercent } from '@/lib/utils';
import type { AdminPublishingCounts, PostCreatedVia } from '@/types/admin/posts';
import type { AdminStat } from '@/types/admin/shared';
import type { TableColumn } from '@/types/table';

const ORIGIN_LABELS: Record<PostCreatedVia, string> = {
    web: 'Web app',
    api: 'REST API',
    mcp: 'AI apps (MCP)',
    repurpose: 'Repurpose',
};

export const originLabel = (origin: PostCreatedVia): string => ORIGIN_LABELS[origin];

export const publishingStats = (counts: AdminPublishingCounts): AdminStat[] => [
    { key: 'published', label: 'Published', value: formatFullNumber(counts.published) },
    { key: 'failed', label: 'Failed', value: formatFullNumber(counts.failed) },
    { key: 'failure-rate', label: 'Failure rate', value: formatPercent(counts.failure_rate, 1) },
];

export const PUBLISHING_COUNT_COLUMNS: TableColumn[] = [
    { key: 'published', label: 'Published', numeric: true },
    { key: 'failed', label: 'Failed', numeric: true },
    { key: 'failure_rate', label: 'Failure rate', numeric: true },
];
