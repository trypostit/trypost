import { containsXLink } from '@/lib/app/xLinks';
import { filled } from '@/lib/helpers';
import { isImage } from '@/lib/mediaType';
import type { MediaItem } from '@/types/app/media';

/** What `App\Enums\Wallet\Operation::priceMicros()` charges, in micro-dollars. */
export const X_POST_CREATE_PRICE_MICROS = 15_000;
const X_POST_CREATE_WITH_LINK_PRICE_MICROS = 200_000;
const X_MEDIA_METADATA_CREATE_PRICE_MICROS = 5_000;

export interface XCostSegment {
    text: string;
    media: Pick<MediaItem, 'type' | 'mime_type' | 'path' | 'meta'>[];
    isPoll: boolean;
}

const createPriceMicros = (text: string, tlds: ReadonlySet<string>): number => {
    if (containsXLink(text, tlds)) {
        return X_POST_CREATE_WITH_LINK_PRICE_MICROS;
    }

    return X_POST_CREATE_PRICE_MICROS;
};

const altTextCount = (segment: XCostSegment): number => {
    if (segment.isPoll) {
        return 0;
    }

    return segment.media.filter(
        (item) => isImage(item) && filled(item.meta?.alt_text),
    ).length;
};

/** What publishing these segments costs, as `XPublishCost::unpaidCostMicros()` prices a post nothing of which went out yet. */
export const xPostCostMicros = (
    segments: XCostSegment[],
    tlds: ReadonlySet<string>,
): number =>
    segments.reduce(
        (total, segment) =>
            total +
            createPriceMicros(segment.text, tlds) +
            altTextCount(segment) * X_MEDIA_METADATA_CREATE_PRICE_MICROS,
        0,
    );
