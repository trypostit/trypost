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

export interface WalletStatus {
    balance_micros: number;
    can_add_funds: boolean;
    needs_subscription: boolean;
    owner_name: string;
    has_x_channel: boolean;
}
