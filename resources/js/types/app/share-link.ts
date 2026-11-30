export const SHARE_LINK_EXPIRY_OPTIONS = [3600, 86400, 604800] as const;

export type ShareLinkStatus = 'active' | 'expired' | 'revoked';

export type ShareLinkPageStatus = ShareLinkStatus | 'unavailable';

export interface ConnectedShareChannel {
    id: string;
    platform: string;
    name: string | null;
    username: string | null;
    avatar: string | null;
}

export interface ShareLink {
    id: string;
    label: string | null;
    status: ShareLinkStatus;
    url?: string;
    expires_at: string;
    created_at: string;
    creator: string | null;
    channels: ConnectedShareChannel[];
}
