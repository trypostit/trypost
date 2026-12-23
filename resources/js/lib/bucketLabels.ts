import date from '@/date';
import type { BucketResolution, DateRange } from '@/types/analytics';

/** The days a week covers: "5 Oct – 11 Oct". */
export const weekLabel = (week: DateRange): string =>
    `${date.formatMonthDay(week.start)} – ${date.formatMonthDay(week.end)}`;

export const monthLabel = (day: string): string => {
    const [year, month] = day.split('-').map(Number);

    return date.formatMonthYear(month, year);
};

/** A bucket on the chart's time axis: the month for monthly buckets, else the day it starts. */
export const axisBucketLabel = (
    bucket: { start: string },
    resolution: BucketResolution,
): string => {
    if (resolution === 'monthly') {
        return monthLabel(bucket.start);
    }

    return date.formatMonthDay(bucket.start);
};

/** A bucket as its column's label: the month, the day, or the days a week covers. */
export const bucketRangeLabel = (
    bucket: DateRange,
    resolution: BucketResolution,
): string => {
    if (resolution === 'monthly' || bucket.start === bucket.end) {
        return axisBucketLabel(bucket, resolution);
    }

    return weekLabel(bucket);
};
