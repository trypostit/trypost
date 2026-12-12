export type TransactionType =
    | 'top_up'
    | 'auto_top_up'
    | 'charge'
    | 'refund'
    | 'adjustment';

export type WalletAdjustmentReason =
    | 'card_refund'
    | 'refund_canceled'
    | 'chargeback';

export interface WalletAutoTopUp {
    enabled: boolean;
    threshold_dollars: number | null;
    amount_dollars: number | null;
    monthly_limit_dollars: number | null;
    threshold: string | null;
    amount: string | null;
    monthly_limit: string | null;
    failed: boolean;
    failed_at: string | null;
}

export interface Wallet {
    balance: string;
    is_subscribed: boolean;
    has_card: boolean;
    auto_top_up: WalletAutoTopUp;
    top_up: {
        presets: number[];
        min: number;
        max: number;
    };
}

export interface WalletTransaction {
    id: string;
    type: TransactionType;
    adjustment_reason: WalletAdjustmentReason | null;
    operation: string | null;
    quantity: number;
    is_credit: boolean;
    amount: string;
    balance_after: string;
    post_id: string | null;
    created_at: string;
}

export interface WalletTransactionPage {
    data: WalletTransaction[];
}

export interface WalletStatus {
    balance_micros: number;
    can_add_funds: boolean;
    needs_subscription: boolean;
    owner_name: string;
    has_x_channel: boolean;
}
