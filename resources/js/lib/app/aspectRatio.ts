/** Mirrors ContentTypeCompatibleWithMedia::roundAspectRatio(): two decimals, as the warning shows them, rounded the same way on both sides. */
export const roundAspectRatio = (ratio: number): number => Math.floor(ratio * 100 + 0.5) / 100;
