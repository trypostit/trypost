import {
    billingBalanceTabUrl,
    billingPlanTabUrl,
} from '@/lib/app/billingLinks';
import type { WalletStatus } from '@/types/app/wallet';

export type WalletPromptKind = 'top-up' | 'subscribe';

export interface WalletPromptCopy {
    message: string;
    link: string;
}

export interface WalletPrompt extends WalletPromptCopy {
    kind: WalletPromptKind;
    href: string;
}

export const walletPrompt = (
    wallet: WalletStatus,
    copy: Record<WalletPromptKind, WalletPromptCopy>,
): WalletPrompt | null => {
    if (wallet.can_top_up) {
        return {
            kind: 'top-up',
            href: billingBalanceTabUrl(),
            ...copy['top-up'],
        };
    }

    if (wallet.needs_subscription) {
        return {
            kind: 'subscribe',
            href: billingPlanTabUrl(),
            ...copy.subscribe,
        };
    }

    return null;
};
