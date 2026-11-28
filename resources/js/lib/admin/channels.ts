import { getPlatformLabel } from '@/composables/usePlatformLogo';
import { filled } from '@/lib/helpers';
import type { BadgeVariant } from '@/types/admin/shared';
import { isConnectionLost } from '@/types/app/social-account';
import type { SocialAccountStatusValue } from '@/types/social-account-status';

const CHANNEL_STATUSES: Record<SocialAccountStatusValue, { label: string; variant: BadgeVariant }> = {
    connected: { label: 'Connected', variant: 'success' },
    token_expired: { label: 'Needs reconnect', variant: 'warning' },
    disconnected: { label: 'Disconnected', variant: 'destructive' },
};

export const channelStatus = (status: SocialAccountStatusValue): { label: string; variant: BadgeVariant } =>
    CHANNEL_STATUSES[status];

export const needsReconnect = (status: SocialAccountStatusValue): boolean => isConnectionLost({ status });

export const channelDisplayName = (name: string | null, platform: string): string => {
    if (filled(name)) {
        return name;
    }

    return getPlatformLabel(platform);
};

export const channelStatusLabel = (status: SocialAccountStatusValue | null): string => {
    if (filled(status)) {
        return channelStatus(status).label;
    }

    return 'Channel gone';
};
