import { formatMoney } from '@/lib/utils';

/** X reports its credits and prices in dollars; `formatMoney` takes cents. */
export const dollarsToCents = (dollars: number): number => dollars * 100;

export const formatDollars = (dollars: number, maximumFractionDigits = 2): string =>
    formatMoney(dollarsToCents(dollars), maximumFractionDigits);

export const formatMoneyRounded = (cents: number): string => formatMoney(cents, 0);
