import { getMediaRulesForContentType } from '@/composables/app/useMediaRules';
import { hundredths } from '@/lib/app/aspectRatio';
import { isImage } from '@/lib/mediaType';
import { ContentType } from '@/types/app/content-type';
import type { MediaItem } from '@/types/app/media';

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

        const ratio = hundredths(width / height);

        if (ratio < hundredths(min) || ratio > hundredths(max)) {
            return [{ index, ratio: ratio / 100, min, max }];
        }

        return [];
    });
};
