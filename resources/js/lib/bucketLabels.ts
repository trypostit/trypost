import date from '@/date';
import dayjs from '@/dayjs';
import type { BucketResolution, DateRange } from '@/types/analytics';

export const weekLabel = (week: DateRange): string =>
    `${date.formatMonthDay(week.start)} – ${date.formatMonthDay(week.end)}`;

export const monthLabel = (day: string): string => {
    const month = dayjs(day);

    return date.formatMonthYear(month.month() + 1, month.year());
};

export const axisBucketLabel = (
    bucket: { start: string },
    resolution: BucketResolution,
): string => {
    if (resolution === 'monthly') {
        return monthLabel(bucket.start);
    }

    return date.formatMonthDay(bucket.start);
};

export const compactAxisBucketLabel = (
    bucket: { start: string },
    resolution: BucketResolution,
): string => {
    if (resolution === 'monthly') {
        return axisBucketLabel(bucket, resolution);
    }

    return date.formatNumericMonthDay(bucket.start);
};

export const bucketRangeLabel = (
    bucket: DateRange,
    resolution: BucketResolution,
): string => {
    if (resolution === 'monthly') {
        return axisBucketLabel(bucket, resolution);
    }

    if (bucket.start === bucket.end) {
        return axisBucketLabel(bucket, resolution);
    }

    return weekLabel(bucket);
};
