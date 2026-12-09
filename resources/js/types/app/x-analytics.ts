export type XAnalyticsEstimate = {
    post: string;
    followers: string;
};

export interface XAnalyticsChannel {
    id: string;
    x_analytics_enabled?: boolean;
    can_toggle_x_analytics?: boolean;
}
