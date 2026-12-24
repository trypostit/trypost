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

export const compactAxisLabels = (
    buckets: { start: string }[],
    indexes: number[],
    resolution: BucketResolution,
): Map<number, string> => {
    const labels = new Map<number, string>();
    const unit = resolution === 'monthly' ? 'YYYY' : 'YYYY-MM';
    const shown = indexes
        .map((index) => ({ index, bucket: buckets[index] }))
        .filter((tick): tick is { index: number; bucket: { start: string } } =>
            Boolean(tick.bucket),
        );
    const periods = shown.map(({ bucket }) => dayjs(bucket.start).format(unit));
    const spansPeriods = new Set(periods).size > 1;

    shown.forEach(({ index, bucket }, position) => {
        const marked =
            spansPeriods && periods[position] !== periods[position - 1];

        if (resolution === 'monthly') {
            labels.set(
                index,
                marked
                    ? monthLabel(bucket.start)
                    : date.formatShortMonth(dayjs(bucket.start).month() + 1),
            );

            return;
        }

        labels.set(
            index,
            marked
                ? date.formatMonthDay(bucket.start)
                : date.formatDayOfMonth(bucket.start),
        );
    });

    return labels;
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
