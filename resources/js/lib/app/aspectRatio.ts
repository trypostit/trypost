/** Mirrors ContentTypeCompatibleWithMedia::hundredths(): `floor(x + 0.5)`, not a rounding function, so both sides agree. */
export const hundredths = (ratio: number): number => Math.floor(ratio * 100 + 0.5);
