import type { BadgeVariant } from '@/components/ui/badge';
import { humanize } from '@/lib/admin/format';
import { filled } from '@/lib/helpers';
import type { AdminSubscriptionPlan } from '@/types/admin/billing';

const STATES: Record<string, { label: string; variant: BadgeVariant }> = {
    active: { label: 'Active', variant: 'success' },
    trialing: { label: 'Trialing', variant: 'info' },
    past_due: { label: 'Past due', variant: 'destructive-subtle' },
    unpaid: { label: 'Unpaid', variant: 'destructive-subtle' },
    incomplete: { label: 'Incomplete', variant: 'destructive-subtle' },
    incomplete_expired: { label: 'Incomplete expired', variant: 'destructive-subtle' },
    cancelling: { label: 'Cancelling', variant: 'warning' },
    canceled: { label: 'Canceled', variant: 'secondary' },
};

export const subscriptionState = (state: string): { label: string; variant: BadgeVariant } => {
    const known = STATES[state];

    if (filled(known)) {
        return known;
    }

    return { label: humanize(state), variant: 'secondary' };
};

const KNOWN_INTERVALS = ['monthly', 'yearly'];

export const subscriptionPlanLabel = (plan: AdminSubscriptionPlan): string => {
    if (KNOWN_INTERVALS.includes(plan.interval)) {
        return `${plan.name} · ${plan.interval}`;
    }

    return plan.name;
};
