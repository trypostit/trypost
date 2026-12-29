import { InertiaLinkProps } from '@inertiajs/vue3';
import type { Component } from 'vue';

import type { ContentTypeMediaRule } from '@/lib/app/contentTypeMediaRules';
import type {
    DefaultPostAction,
    Theme,
    TimeFormat,
    WeekStart,
} from '@/preferences';
import type { CropPresetValue } from '@/types/app/crop-preset';
import type { FeatureFlags } from '@/types/app/feature-flags';
import type { InboxCounts } from '@/types/app/inbox';
import type { AuthPlan, Features, PlanOption } from '@/types/app/plan';
import type { PostingStreak } from '@/types/app/posting-streak';
import type { AvailablePlatform } from '@/types/app/social-account';
import type { WalletStatus, XPublishPrices } from '@/types/app/wallet';
import type { ScrollChangelogEntries, SharedChangelog } from '@/types/changelog';

export type { AuthPlan, Features, PlanOption } from '@/types/app/plan';
export type { BillingInterval } from '@/types/billing';
export type { WelcomeStep } from '@/types/app/welcome';

export interface Workspace {
    id: string;
    name: string;
    logo_url: string | null;
    is_owner?: boolean;
    is_admin?: boolean;
    requires_approval?: boolean;
    [key: string]: unknown;
}

export interface AuthAccount {
    id: string;
    name: string;
    created_at: string | null;
}

export interface Auth {
    user: User;
    currentWorkspace: Workspace | null;
    workspaces: Workspace[];
    account: AuthAccount | null;
    plan: AuthPlan | null;
    hasActiveSubscription: boolean;
    subscriptionPastDue: boolean;
}

export interface Usage {
    workspaceCount: number;
    socialAccountCount: number;
    memberCount: number;
    pendingInviteCount: number;
    postCount: number;
}

export interface FlashData {
    banner?: string;
    bannerStyle?: 'success' | 'danger' | 'info' | 'warning';
    success?: string;
    error?: string;
    warning?: string;
    info?: string;
    plainToken?: string;
    conversion_event?: string;
    createdLabel?: { id: string; name: string; color: string };
    createdPosts?: { id: string; social_account_id: string | null }[];
    [key: string]: unknown;
}

export interface NavItem {
    title: string;
    href: NonNullable<InertiaLinkProps['href']>;
    icon?: Component;
    isActive?: boolean;
    activePattern?: string;
    exact?: boolean;
    excludeActive?: string[];
    badge?: string;
    count?: number;
    countTestId?: string;
    countHighlighted?: boolean;
}

export interface LegalLinks {
    terms: string;
    privacy: string;
}

export interface CanvaPresetOption {
    value: string;
    width: number;
    height: number;
    is_default: boolean;
}

export interface MediaSourceOption {
    source: 'google_drive' | 'google_photos' | 'canva' | 'giphy' | 'unsplash';
    label: string;
    config: Record<string, string>;
    presets?: CanvaPresetOption[];
}

export interface MediaUploadLimits {
    max_bytes: { image: number; video: number; document: number };
    extensions: { image: string[]; video: string[]; document: string[] };
    upload_retention_hours: number;
    heic: boolean;
}

export interface SharedData {
    name: string;
    auth: Auth;
    flash: FlashData;
    selfHosted: boolean;
    legal: LegalLinks;
    contentTypeMediaRules?: Record<string, ContentTypeMediaRule>;
    defaultCropPresets?: CropPresetValue[];
    features?: Features | null;
    featureFlags?: FeatureFlags | null;
    usage?: Usage | null;
    plans?: PlanOption[];
    mediaSources?: { menu: MediaSourceOption[] } | null;
    referralSources?: string[] | null;
    mcpPrompt?: { mcp_url: string } | null;
    postingStreak?: PostingStreak | null;
    inboxCounts?: InboxCounts;
    connectablePlatforms?: AvailablePlatform[];
    changelog?: SharedChangelog | null;
    changelogEntries?: ScrollChangelogEntries;
    mediaUploadLimits?: MediaUploadLimits | null;
    toursEnabled?: boolean;
    walletStatus?: WalletStatus | null;
    xLinkTlds?: string[];
    xPublishPrices?: XPublishPrices;
    languages?: Language[];
    applicationUrl: string;
    env: string;
    impersonating: boolean;
    tracking: boolean;
    [key: string]: unknown;
}

export type AppPageProps<
    T extends Record<string, unknown> = Record<string, unknown>,
> = T & SharedData;

/** A provider people sign in with besides their password. */
export type SocialProvider = 'google' | 'github';

export interface User {
    id: string;
    name: string;
    first_name: string;
    email: string;
    has_photo: boolean;
    photo_url: string | null;
    timezone: string;
    theme: Theme;
    time_format: TimeFormat;
    week_starts_on: WeekStart;
    default_post_action: DefaultPostAction;
    email_verified_at: string | null;
    can_access_admin: boolean;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
}

export type BreadcrumbItem = {
    title: string;
    href?: string;
};

export interface PinterestBoard {
    id: string;
    name: string;
    cover_url?: string | null;
}

/** Per-account payload from ListPinterestBoards (Inertia + API/MCP). */
export interface PinterestBoardsPayload {
    boards: PinterestBoard[];
    truncated: boolean;
}

export interface Language {
    code: string;
    name: string;
    dir: string;
    flag: string;
}
