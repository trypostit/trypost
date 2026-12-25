import { containsXLink } from '@/lib/app/xLinks';
import type { XPublishPrices } from '@/types/app/wallet';

/** What sending this reply costs on X, as `AssertXInboxWrite::operationFor()` prices a reply. */
export const xReplyCostMicros = (
    text: string,
    tlds: readonly string[],
    prices: XPublishPrices,
): number => {
    if (containsXLink(text, tlds)) {
        return prices.post_create_with_link_micros;
    }

    return prices.post_create_micros;
};

export const xMessageCostMicros = (prices: XPublishPrices): number =>
    prices.dm_create_micros;
