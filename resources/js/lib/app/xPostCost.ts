import { containsXLink } from '@/lib/app/xLinks';
import { filled } from '@/lib/helpers';
import { isImage } from '@/lib/mediaType';
import type { MediaItem } from '@/types/app/media';

/** What `App\Enums\Wallet\WalletOperation::priceMicros()` charges, in micro-dollars. */
export const X_POST_CREATE_MICROS = 15_000;
const X_POST_CREATE_WITH_URL_MICROS = 200_000;
const X_MEDIA_METADATA_CREATE_MICROS = 5_000;

/** One post of an X thread: its text as X receives it, its media, and whether it is a poll. */
export interface XCostSegment {
    text: string;
    media: Pick<MediaItem, 'type' | 'mime_type' | 'path' | 'meta'>[];
    poll: boolean;
}

const createMicros = (text: string, tlds: ReadonlySet<string>): number => {
    if (containsXLink(text, tlds)) {
        return X_POST_CREATE_WITH_URL_MICROS;
    }

    return X_POST_CREATE_MICROS;
};

const altTextCount = (segment: XCostSegment): number => {
    if (segment.poll) {
        return 0;
    }

    return segment.media.filter(
        (item) => isImage(item) && filled(item.meta?.alt_text),
    ).length;
};

/** What publishing these segments costs, as `XPublishCost::remainingMicros()` prices a post nothing of which went out yet. */
export const xPostCostMicros = (
    segments: XCostSegment[],
    tlds: ReadonlySet<string>,
): number =>
    segments.reduce(
        (total, segment) =>
            total +
            createMicros(segment.text, tlds) +
            altTextCount(segment) * X_MEDIA_METADATA_CREATE_MICROS,
        0,
    );
