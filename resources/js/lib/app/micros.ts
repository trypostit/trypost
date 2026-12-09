const MICROS_PER_DOLLAR = 1_000_000;
const MICROS_PER_CENT = 10_000;
const MICROS_PER_MILL = 1_000;

const formatAbsolute = (absolute: number): string => {
    const isSubDollarFraction = absolute < MICROS_PER_DOLLAR && absolute % MICROS_PER_CENT !== 0;

    if (isSubDollarFraction) {
        const mills = Math.floor((absolute + MICROS_PER_MILL / 2) / MICROS_PER_MILL);

        if (mills % 10 !== 0) {
            return `$0.${String(mills).padStart(3, '0')}`;
        }
    }

    const cents = Math.floor((absolute + MICROS_PER_CENT / 2) / MICROS_PER_CENT);
    const dollars = Math.floor(cents / 100).toLocaleString('en-US');

    return `$${dollars}.${String(cents % 100).padStart(2, '0')}`;
};

export const formatMicros = (micros: number): string => {
    const text = formatAbsolute(Math.abs(micros));

    if (micros < 0 && text !== '$0.00') {
        return `-${text}`;
    }

    return text;
};
