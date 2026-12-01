import { filled } from '@/lib/helpers';
import { show as userShow } from '@/routes/admin/users';

export const planName = (plan: string | null): string => {
    if (filled(plan)) {
        return plan;
    }

    return 'No plan';
};

export const customerName = (name: string | null): string => {
    if (filled(name)) {
        return name;
    }

    return 'Deleted user';
};

export const billingUrl = (userId: string): string => userShow.url(userId, { query: { tab: 'billing' } });
