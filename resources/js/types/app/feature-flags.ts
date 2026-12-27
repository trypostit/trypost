export interface FeatureFlags {
    inbox: boolean;
}

export type FeatureFlag = keyof FeatureFlags;
