export const MICROS_PER_DOLLAR = 1_000_000;

const MICROS_PER_MILL = 1_000;

const formatAbsoluteMicros = (absolute: number): string => {
    const mills = Math.floor((absolute + MICROS_PER_MILL / 2) / MICROS_PER_MILL);
    const dollars = Math.floor(mills / 1000).toLocaleString('en-US');

    if (mills % 10 !== 0) {
        return `$${dollars}.${String(mills % 1000).padStart(3, '0')}`;
    }

    return `$${dollars}.${String(Math.floor((mills % 1000) / 10)).padStart(2, '0')}`;
};

export const formatMicros = (micros: number): string => {
    const text = formatAbsoluteMicros(Math.abs(micros));

    if (micros >= 0 || text === '$0.00') {
        return text;
    }

    return `-${text}`;
};

export const formatDollars = (dollars: number): string =>
    formatMicros(dollars * MICROS_PER_DOLLAR);
