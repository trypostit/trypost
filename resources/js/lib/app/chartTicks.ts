import { range } from '@/lib/helpers';

const MAX_TICKS = 8;

const LABEL_GAP = 8;

/** `ticks` bucket indexes spread over `count` buckets, the first and last always among them. */
export const evenTickIndexes = (count: number, ticks: number): number[] => {
    if (count <= 0) {
        return [];
    }

    if (count === 1) {
        return [0];
    }

    return range(0, ticks - 1).map((tick) => Math.round((tick * (count - 1)) / (ticks - 1)));
};

/** Skipping one bucket here and none there reads as a mistake, so a tick set names every bucket or skips some at every step. */
const spreadsEvenly = (count: number, ticks: number): boolean => {
    if (ticks === count) {
        return true;
    }

    return (count - 1) / (ticks - 1) >= 2;
};

const labelsFit = (indexes: number[], widths: number[], bucketWidth: number): boolean =>
    indexes.slice(1).every((index, position) => {
        const distance = (index - indexes[position]) * bucketWidth;

        return distance >= (widths[position] + widths[position + 1]) / 2 + LABEL_GAP;
    });

/** The most ticks whose labels, as wide as `widthsOf` measures them, sit side by side; never fewer than the first and last. */
export const fittingTickIndexes = (
    count: number,
    bucketWidth: number,
    widthsOf: (indexes: number[]) => number[],
): number[] => {
    const fewest = Math.min(count, 2);
    const candidates = range(Math.min(count, MAX_TICKS), fewest)
        .filter((ticks) => spreadsEvenly(count, ticks))
        .map((ticks) => evenTickIndexes(count, ticks));

    return (
        candidates.find((indexes) => labelsFit(indexes, widthsOf(indexes), bucketWidth)) ??
        evenTickIndexes(count, fewest)
    );
};
