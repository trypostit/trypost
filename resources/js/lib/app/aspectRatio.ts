import { getMediaRulesForContentType } from '@/composables/app/useMediaRules';
import { isImage } from '@/lib/mediaType';
import { ContentType } from '@/types/app/content-type';
import type { MediaItem } from '@/types/app/media';

/**
 * Mirror ContentTypeCompatibleWithMedia::ceilAspectRatio() / floorAspectRatio(): the check is exact,
 * the warning rounds away from the bound, and toFixed(6) drops float noise before rounding.
 */
export const ceilAspectRatio = (ratio: number): number => Math.ceil(Number((ratio * 100).toFixed(6))) / 100;

export const floorAspectRatio = (ratio: number): number => Math.floor(Number((ratio * 100).toFixed(6))) / 100;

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

        const ratio = width / height;

        if (ratio < min) {
            return [{ index, ratio: floorAspectRatio(ratio), min, max }];
        }

        if (ratio > max) {
            return [{ index, ratio: ceilAspectRatio(ratio), min, max }];
        }

        return [];
    });
};
