export type XAnalyticsEstimate = {
    per_post: string;
    followers_per_month: string;
};

export interface XAnalyticsChannel {
    id: string;
    analytics_enabled: boolean;
    can_toggle_x_analytics: boolean;
}
