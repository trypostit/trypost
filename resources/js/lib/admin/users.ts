import { filled } from '@/lib/helpers';

export const planName = (plan: string | null): string => {
    if (filled(plan)) {
        return plan;
    }

    return 'No plan';
};
