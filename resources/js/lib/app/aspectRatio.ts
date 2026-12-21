import { getMediaRulesForContentType } from '@/composables/app/useMediaRules';
import { filled } from '@/lib/helpers';
import { isImage } from '@/lib/mediaType';
import { ContentType } from '@/types/app/content-type';
import type { MediaItem } from '@/types/app/media';

/** Mirror of ContentTypeCompatibleWithMedia::ceilAspectRatio() / floorAspectRatio(). */
const ceilAspectRatio = (ratio: number): number => Math.ceil(Number((ratio * 100).toFixed(6))) / 100;

const floorAspectRatio = (ratio: number): number => Math.floor(Number((ratio * 100).toFixed(6))) / 100;

export interface AspectRatioIssue {
    key: 'aspect_ratio_too_narrow' | 'aspect_ratio_too_wide';
    current: number;
    boundName: 'min' | 'max';
    bound: number;
}

/** Mirror of ContentTypeCompatibleWithMedia::aspectRatioViolation(). */
export const aspectRatioIssue = (ratio: number, min?: number, max?: number): AspectRatioIssue | null => {
    if (filled(min) && ratio < min) {
        return { key: 'aspect_ratio_too_narrow', current: floorAspectRatio(ratio), boundName: 'min', bound: min };
    }

    if (filled(max) && ratio > max) {
        return { key: 'aspect_ratio_too_wide', current: ceilAspectRatio(ratio), boundName: 'max', bound: max };
    }

    return null;
};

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

    if (!filled(min)) {
        return [];
    }

    if (!filled(max)) {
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

        const issue = aspectRatioIssue(width / height, min, max);

        if (filled(issue)) {
            return [{ index, ratio: issue.current, min, max }];
        }

        return [];
    });
};
