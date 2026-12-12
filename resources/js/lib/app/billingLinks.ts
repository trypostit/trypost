import { index as billingIndex } from '@/routes/app/billing';

export const billingBalanceTabUrl = (): string => billingIndex.url({ query: { tab: 'balance' } });

export const billingPlanTabUrl = (): string => billingIndex.url({ query: { tab: 'plan' } });
