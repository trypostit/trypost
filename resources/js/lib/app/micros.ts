const MICROS_PER_DOLLAR = 1_000_000;

const MICROS_PER_MILL = 1_000;

const roundToMills = (micros: number): number =>
    Math.floor((Math.abs(micros) + MICROS_PER_MILL / 2) / MICROS_PER_MILL);

const formatMills = (mills: number): string => {
    const dollars = Math.floor(mills / 1000).toLocaleString('en-US');

    if (mills % 10 !== 0) {
        return `$${dollars}.${String(mills % 1000).padStart(3, '0')}`;
    }

    return `$${dollars}.${String(Math.floor((mills % 1000) / 10)).padStart(2, '0')}`;
};

export const formatMicros = (micros: number): string => {
    const mills = roundToMills(micros);
    const text = formatMills(mills);

    if (micros >= 0 || mills === 0) {
        return text;
    }

    return `-${text}`;
};

export const formatDollars = (dollars: number): string =>
    formatMicros(dollars * MICROS_PER_DOLLAR);
