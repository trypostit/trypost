import { filled } from '@/lib/helpers';
import { show as userShow } from '@/routes/admin/users';

export const customerName = (name: string | null): string => {
    if (filled(name)) {
        return name;
    }

    return 'Deleted user';
};

export const planName = (plan: string | null): string => {
    if (filled(plan)) {
        return plan;
    }

    return 'No plan';
};

export const profileUrl = (userId: string): string => userShow.url(userId);

export const billingUrl = (userId: string): string =>
    userShow.url(userId, { query: { tab: 'billing' } });
