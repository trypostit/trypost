import { containsXLink } from '@/lib/app/xLinks';
import { filled } from '@/lib/helpers';
import { isImage } from '@/lib/mediaType';
import type { MediaItem } from '@/types/app/media';
import type { XPublishPrices } from '@/types/app/wallet';

export interface XCostSegment {
    text: string;
    media: Pick<MediaItem, 'type' | 'mime_type' | 'path' | 'meta'>[];
    isPoll: boolean;
}

export const xCreatePriceMicros = (
    text: string,
    tlds: readonly string[],
    prices: XPublishPrices,
): number => {
    if (containsXLink(text, tlds)) {
        return prices.post_create_with_link_micros;
    }

    return prices.post_create_micros;
};

const chargesAltText = (item: XCostSegment['media'][number]): boolean => {
    if (!isImage(item)) {
        return false;
    }

    return filled(item.meta?.alt_text);
};

const altTextCount = (segment: XCostSegment): number => {
    if (segment.isPoll) {
        return 0;
    }

    return segment.media.filter(chargesAltText).length;
};

/** What publishing these segments costs, as `PriceUnpaidXPost::execute()` prices a post nothing of which went out yet. */
export const xPostCostMicros = (
    segments: XCostSegment[],
    tlds: readonly string[],
    prices: XPublishPrices,
): number =>
    segments.reduce(
        (total, segment) =>
            total +
            xCreatePriceMicros(segment.text, tlds, prices) +
            altTextCount(segment) * prices.media_metadata_create_micros,
        0,
    );
