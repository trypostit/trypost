export interface XHistoryEstimate {
    count: number;
    cost: string;
}

export interface XAnalyticsEstimate {
    per_post: string;
    followers_per_month: string;
    history: XHistoryEstimate | null;
}

export interface XAnalyticsChannel {
    id: string;
    analytics_enabled: boolean;
    can_toggle_x_analytics: boolean;
}
