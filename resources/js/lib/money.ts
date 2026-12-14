const CENTS_PER_DOLLAR = 100;

const MICROS_PER_DOLLAR = 1_000_000;

const MICROS_PER_CENT = 10_000;

const MIN_FRACTION_DIGITS = 2;

const MICROS_MAX_FRACTION_DIGITS = 3;

export const centsToDollars = (cents: number): number => cents / CENTS_PER_DOLLAR;

export const dollarsToCents = (dollars: number): number => dollars * CENTS_PER_DOLLAR;

export const microsToDollars = (micros: number): number => micros / MICROS_PER_DOLLAR;

export const microsToCents = (micros: number): number => micros / MICROS_PER_CENT;

export const currency = (dollars: number, maxPrecision = MIN_FRACTION_DIGITS): string =>
    new Intl.NumberFormat('en-US', {
        style: 'currency',
        currency: 'USD',
        minimumFractionDigits: Math.min(MIN_FRACTION_DIGITS, maxPrecision),
        maximumFractionDigits: maxPrecision,
        signDisplay: 'negative',
    }).format(dollars);

export const currencyFromCents = (cents: number, maxPrecision = MIN_FRACTION_DIGITS): string =>
    currency(centsToDollars(cents), maxPrecision);

export const currencyFromMicros = (micros: number): string =>
    currency(microsToDollars(micros), MICROS_MAX_FRACTION_DIGITS);
