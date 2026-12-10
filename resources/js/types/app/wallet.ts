export type WalletTransactionType =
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
    threshold: number | null;
    amount: number | null;
    monthly_limit: number | null;
    threshold_formatted: string | null;
    amount_formatted: string | null;
    monthly_limit_formatted: string | null;
    failed: boolean;
    failed_at: string | null;
}

export interface Wallet {
    balance: string;
    can_fund: boolean;
    has_card: boolean;
    auto_top_up: WalletAutoTopUp;
    top_up: {
        presets: number[];
        min: number;
        max: number;
    };
}

export interface WalletTopUpQuote {
    currency: 'usd' | 'brl';
    rate: number | null;
}

export interface WalletTransaction {
    id: string;
    type: WalletTransactionType;
    adjustment_reason: WalletAdjustmentReason | null;
    operation: string | null;
    quantity: number;
    amount: string;
    balance_after: string;
    post_id: string | null;
    created_at: string;
}

export interface WalletLedger {
    data: WalletTransaction[];
}

export interface WalletStatus {
    balance_micros: number;
    can_fund: boolean;
    needs_subscription: boolean;
    owner_name: string;
    has_x_channel: boolean;
}
