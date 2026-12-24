export const PIXELS_PER_TICK = 56;

export const MAX_TICKS = 8;

export const tickCountFor = (plotWidth: number): number =>
    Math.min(MAX_TICKS, Math.max(2, Math.floor(plotWidth / PIXELS_PER_TICK)));

export const evenTickIndexes = (count: number, ticks: number): number[] => {
    if (count <= 0) {
        return [];
    }

    const shown = Math.min(count, Math.max(2, Math.floor(ticks)));

    if (shown === 1) {
        return [0];
    }

    return Array.from({ length: shown }, (_, index) =>
        Math.round((index * (count - 1)) / (shown - 1)),
    );
};
