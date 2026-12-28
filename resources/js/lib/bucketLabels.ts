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

const PERIOD_UNITS: Record<BucketResolution, 'month' | 'year'> = {
    daily: 'month',
    weekly: 'month',
    monthly: 'year',
};

/** A bucket's label on a narrow axis: the month (or a month's year) only when it differs from the label before it. */
export const compactBucketLabel = (
    bucket: { start: string },
    before: { start: string } | undefined,
    resolution: BucketResolution,
): string => {
    if (!before || !dayjs(bucket.start).isSame(before.start, PERIOD_UNITS[resolution])) {
        return axisBucketLabel(bucket, resolution);
    }

    if (resolution === 'monthly') {
        return date.formatShortMonth(dayjs(bucket.start).month() + 1);
    }

    return date.formatDayOfMonth(bucket.start);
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
