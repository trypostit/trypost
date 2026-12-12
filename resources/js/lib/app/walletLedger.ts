import { filled } from '@/lib/helpers';
import type { WalletTransaction } from '@/types/app/wallet';

type Translate = (key: string, replacements?: Record<string, string>) => string;

const operationLabel = (operation: string, translate: Translate): string =>
    translate(`billing.wallet.operations.${operation.replaceAll('.', '_')}`);

const baseLabel = (
    transaction: WalletTransaction,
    translate: Translate,
): string => {
    const operation = transaction.operation;
    const adjustmentReason = transaction.adjustment_reason;

    if (filled(adjustmentReason)) {
        return translate(`billing.wallet.types.${adjustmentReason}`);
    }

    if (transaction.type === 'charge' && filled(operation)) {
        return operationLabel(operation, translate);
    }

    if (transaction.type === 'refund' && filled(operation)) {
        return translate('billing.wallet.types.refund_of', {
            operation: operationLabel(operation, translate),
        });
    }

    return translate(`billing.wallet.types.${transaction.type}`);
};

export const transactionLabel = (
    transaction: WalletTransaction,
    translate: Translate,
): string => {
    const description = baseLabel(transaction, translate);

    if (transaction.quantity <= 1) {
        return description;
    }

    return translate('billing.wallet.ledger.quantity', {
        description,
        count: String(transaction.quantity),
    });
};

export const signedAmount = (transaction: WalletTransaction): string => {
    if (transaction.is_credit) {
        return `+${transaction.amount}`;
    }

    return transaction.amount;
};
