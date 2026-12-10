import { index as billingIndex } from '@/routes/app/billing';

export const walletBalanceUrl = (): string => billingIndex.url({ query: { tab: 'balance' } });

export const walletPlanUrl = (): string => billingIndex.url({ query: { tab: 'plan' } });
