import { getMediaRulesForContentType } from '@/composables/app/useMediaRules';
import { isImage } from '@/lib/mediaType';
import { ContentType } from '@/types/app/content-type';
import type { MediaItem } from '@/types/app/media';

/** Mirrors ContentTypeCompatibleWithMedia::roundAspectRatio(): two decimals, as the warning shows them, rounded the same way on both sides. */
export const roundAspectRatio = (ratio: number): number => Math.floor(ratio * 100 + 0.5) / 100;

export interface InstagramImageAspectIssue {
    index: number;
    ratio: number;
    min: number;
    max: number;
}

export const getInstagramImageAspectIssues = (
    contentType: string,
    media: MediaItem[],
): InstagramImageAspectIssue[] => {
    if (contentType !== ContentType.InstagramFeed) {
        return [];
    }

    const { aspectRatioMin: min, aspectRatioMax: max } =
        getMediaRulesForContentType(contentType);

    if (min === undefined || max === undefined) {
        return [];
    }

    return media.flatMap((item, index) => {
        if (!isImage(item)) {
            return [];
        }

        const { width = 0, height = 0 } = item.meta ?? {};
        if (width <= 0 || height <= 0) {
            return [];
        }

        const ratio = roundAspectRatio(width / height);

        if (ratio < roundAspectRatio(min) || ratio > roundAspectRatio(max)) {
            return [{ index, ratio, min, max }];
        }

        return [];
    });
};
