import { filled } from '@/lib/helpers';
import type { PostCreatedVia } from '@/types/admin/posts';

const ORIGIN_LABELS: Record<string, string> = {
    web: 'Web app',
    api: 'REST API',
    mcp: 'AI apps (MCP)',
    repurpose: 'Repurpose',
} satisfies Record<PostCreatedVia, string>;

export const originLabel = (origin: string): string => {
    const label = ORIGIN_LABELS[origin];

    if (filled(label)) {
        return label;
    }

    return origin;
};
