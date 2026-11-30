export type ShareLinkPageStatus =
    | 'active'
    | 'expired'
    | 'revoked'
    | 'unavailable';

export interface ConnectedShareChannel {
    id: string;
    platform: string;
    name: string | null;
    username: string | null;
    avatar: string | null;
}
