import { filled } from '@/lib/helpers';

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
