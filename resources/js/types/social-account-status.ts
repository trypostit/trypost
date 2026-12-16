import { filled } from '@/lib/helpers';

export const SocialAccountStatus = {
    Connected: 'connected',
    Disconnected: 'disconnected',
    TokenExpired: 'token_expired',
} as const;

export type SocialAccountStatusValue =
    (typeof SocialAccountStatus)[keyof typeof SocialAccountStatus];

const CONNECTION_LOST_STATUSES: SocialAccountStatusValue[] = [
    SocialAccountStatus.Disconnected,
    SocialAccountStatus.TokenExpired,
];

/** A channel that can no longer publish until it is reconnected. */
export const isConnectionLost = (
    status: SocialAccountStatusValue | null,
): boolean => {
    if (!filled(status)) {
        return false;
    }

    return CONNECTION_LOST_STATUSES.includes(status);
};
