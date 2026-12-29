export interface WalletAutoTopUp {
    enabled: boolean;
    threshold_dollars: number | null;
    amount_dollars: number | null;
    monthly_limit_dollars: number | null;
    has_failed: boolean;
}

export interface WalletTopUp {
    preset_dollars: number[];
    min_dollars: number;
    max_dollars: number;
}

export interface Wallet {
    balance: string;
    can_top_up: boolean;
    has_card: boolean;
    auto_top_up: WalletAutoTopUp;
    top_up: WalletTopUp;
}

export interface WalletStatus {
    balance_micros: number;
    balance: string;
    can_top_up: boolean;
    needs_subscription: boolean;
    owner_name: string;
}

export interface XPublishPrices {
    post_create_micros: number;
    post_create_with_link_micros: number;
    media_metadata_create_micros: number;
    direct_message_create_micros: number;
}

export type XUnfundedProp = 'xReadsUnfunded' | 'xInboxUnfunded';

export type BalanceReloadProp = 'walletStatus' | XUnfundedProp;
