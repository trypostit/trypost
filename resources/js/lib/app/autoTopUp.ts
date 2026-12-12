import { filled } from '@/lib/helpers';
import type { WalletAutoTopUp } from '@/types/app/wallet';

type Translate = (key: string, replacements?: Record<string, string>) => string;

export const autoTopUpRule = (
    autoTopUp: WalletAutoTopUp,
    translate: Translate,
): string | null => {
    const { enabled, threshold, amount, monthly_limit: monthlyLimit } = autoTopUp;

    if (!enabled) {
        return null;
    }

    if (!filled(threshold)) {
        return null;
    }

    if (!filled(amount)) {
        return null;
    }

    const rule = translate('billing.wallet.auto_top_up.rule', {
        threshold,
        amount,
    });

    if (!filled(monthlyLimit)) {
        return rule;
    }

    const limit = translate('billing.wallet.auto_top_up.rule_limit', {
        limit: monthlyLimit,
    });

    return `${rule} ${limit}`;
};
