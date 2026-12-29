import { reactive } from 'vue';

import type { InboxChannel, InboxSyncError } from '@/types/app/inbox';

const dismissed = reactive(new Set<string>());

const dismissalKey = (channel: InboxChannel, error: InboxSyncError): string =>
    `${channel.id}:${error.kind}:${error.sync_error}`;

/** The per-channel sync banners: "Not now" hides one for the rest of the session. */
export const useInboxSyncErrors = () => {
    const isDismissed = (
        channel: InboxChannel,
        error: InboxSyncError,
    ): boolean => dismissed.has(dismissalKey(channel, error));

    const dismiss = (channel: InboxChannel, error: InboxSyncError): void => {
        dismissed.add(dismissalKey(channel, error));
    };

    return { isDismissed, dismiss };
};
