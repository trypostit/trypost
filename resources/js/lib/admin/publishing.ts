import type { PostCreatedVia } from '@/types/admin/posts';

const ORIGIN_LABELS: Record<PostCreatedVia, string> = {
    web: 'Web app',
    api: 'REST API',
    mcp: 'AI apps (MCP)',
    repurpose: 'Repurpose',
};

export const originLabel = (origin: PostCreatedVia): string => ORIGIN_LABELS[origin];
