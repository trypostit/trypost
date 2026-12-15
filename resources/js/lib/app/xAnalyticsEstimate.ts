import { filled } from '@/lib/helpers';
import type { XAnalyticsEstimate } from '@/types/app/x-analytics';

type Translate = (key: string, replacements?: Record<string, string>) => string;

export const xAnalyticsDescription = (
    translate: Translate,
    key: string,
    estimate: XAnalyticsEstimate,
): string => {
    const description = translate(key, {
        followers_per_month: estimate.followers_per_month,
        per_post: estimate.per_post,
    });

    if (filled(estimate.history)) {
        const history = translate('channels.x_analytics.history_cost', {
            count: String(estimate.history.count),
            cost: estimate.history.cost,
        });

        return `${description} ${history}`;
    }

    return description;
};
