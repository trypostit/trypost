import { filled } from '@/lib/helpers';
import type { XAnalyticsEstimate, XHistoryEstimate } from '@/types/app/x-analytics';

type Translate = (key: string, replacements?: Record<string, string>) => string;

export const withXHistoryCost = (
    translate: Translate,
    text: string,
    history: XHistoryEstimate | null,
): string => {
    if (filled(history)) {
        const cost = translate('channels.x_analytics.history_cost', {
            count: String(history.count),
            cost: history.cost,
        });

        return `${text} ${cost}`;
    }

    return text;
};

export const xAnalyticsDescription = (
    translate: Translate,
    key: string,
    estimate: XAnalyticsEstimate,
): string => {
    return withXHistoryCost(
        translate,
        translate(key, {
            followers_per_month: estimate.followers_per_month,
            per_post: estimate.per_post,
        }),
        estimate.history,
    );
};
