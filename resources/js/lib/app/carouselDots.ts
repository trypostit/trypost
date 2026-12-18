import { clamp } from '@/lib/helpers';

export type CarouselDotSize = 'full' | 'medium' | 'small';

const FULL_DOTS = 3;
const ALL_FULL_UP_TO = 5;
const SIZE_BY_DISTANCE: CarouselDotSize[] = ['full', 'medium', 'small'];

const windowEnd = (windowStart: number): number => windowStart + FULL_DOTS - 1;

/** Instagram keeps three full dots and moves them only as far as the active slide needs. */
export const carouselWindowStart = (
    active: number,
    total: number,
    previousStart: number,
): number => {
    const lastStart = Math.max(0, total - FULL_DOTS);

    if (active < previousStart) {
        return clamp(active, 0, lastStart);
    }

    if (active > windowEnd(previousStart)) {
        return clamp(active - FULL_DOTS + 1, 0, lastStart);
    }

    return clamp(previousStart, 0, lastStart);
};

const distanceFromWindow = (index: number, windowStart: number): number => {
    if (index < windowStart) {
        return windowStart - index;
    }

    if (index > windowEnd(windowStart)) {
        return index - windowEnd(windowStart);
    }

    return 0;
};

export const carouselDotSize = (
    index: number,
    total: number,
    windowStart: number,
): CarouselDotSize | null => {
    if (total <= ALL_FULL_UP_TO) {
        return 'full';
    }

    const distance = distanceFromWindow(index, windowStart);

    if (distance >= SIZE_BY_DISTANCE.length) {
        return null;
    }

    return SIZE_BY_DISTANCE[distance];
};
