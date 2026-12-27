<script setup lang="ts">
import { router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

import InboxNotice from '@/components/app/inbox/InboxNotice.vue';
import { Button } from '@/components/ui/button';
import { useNetworkConnect } from '@/composables/app/useNetworkConnect';
import { useWorkspaceAbilities } from '@/composables/app/useWorkspaceAbilities';
import { getPlatformLabel } from '@/composables/usePlatformLogo';
import date from '@/date';
import { inboxChannelName } from '@/lib/app/inbox/channels';
import { inboxWriteOptions } from '@/lib/app/inbox/reload';
import { filled } from '@/lib/helpers';
import { store as syncChannel } from '@/routes/app/inbox/channel-sync';
import type { InboxChannel, InboxSyncError, InboxTab } from '@/types/app/inbox';
import type { AvailablePlatform } from '@/types/app/social-account';
import { Platform } from '@/types/platform';

const props = defineProps<{
    channel: InboxChannel;
    error: InboxSyncError;
    tab: InboxTab;
}>();

const emit = defineEmits<{
    dismiss: [channel: InboxChannel, error: InboxSyncError];
}>();

const INSTAGRAM_PLATFORMS: string[] = [
    Platform.Instagram,
    Platform.InstagramFacebook,
];

const page = usePage();
const { canManageAccounts, canPublishDirectly } = useWorkspaceAbilities();
const { startConnect } = useNetworkConnect(
    () => (page.props.connectablePlatforms as AvailablePlatform[]) ?? [],
);

const name = computed(() => inboxChannelName(props.channel));
const network = computed(() => getPlatformLabel(props.channel.platform));
const isMessagesUnavailable = computed(
    () => props.error.sync_error === 'messages_unavailable',
);

/** Reviews read as their own word on a channel that has no comments. */
const noun = computed(() => {
    if (props.error.kind === 'review') {
        return 'reviews';
    }

    return props.tab;
});

const titleKey = computed((): string => {
    if (isMessagesUnavailable.value) {
        return 'inbox.sync_error.messages_unavailable_title';
    }

    return `inbox.sync_error.title_${noun.value}`;
});

const messagesUnavailableKey = (): string => {
    if (!canManageAccounts.value) {
        return 'inbox.sync_error.messages_unavailable_member';
    }

    if (INSTAGRAM_PLATFORMS.includes(props.channel.platform)) {
        return 'inbox.sync_error.messages_unavailable_instagram';
    }

    return 'inbox.sync_error.messages_unavailable_description';
};

const descriptionKey = computed((): string => {
    if (isMessagesUnavailable.value) {
        return messagesUnavailableKey();
    }

    if (
        props.error.sync_error === 'permission_missing' &&
        canManageAccounts.value
    ) {
        return 'inbox.sync_error.permission_description';
    }

    if (props.error.sync_error === 'permission_missing') {
        return 'inbox.sync_error.permission_member';
    }

    if (!canManageAccounts.value) {
        return 'inbox.sync_error.failing_member';
    }

    if (filled(props.error.last_synced_at)) {
        return 'inbox.sync_error.failing_description';
    }

    return 'inbox.sync_error.failing_description_never';
});

const canReconnect = computed((): boolean => {
    if (!canManageAccounts.value) {
        return false;
    }

    return !isMessagesUnavailable.value;
});

const isPermissionMissing = computed(
    () => props.error.sync_error === 'permission_missing',
);

/** A missing permission is fixed only by reconnecting, so trying again is not offered and Reconnect leads. */
const canRetry = computed((): boolean => {
    if (!canPublishDirectly.value) {
        return false;
    }

    return !isPermissionMissing.value;
});

const reconnectVariant = computed((): 'default' | 'outline' => {
    if (isPermissionMissing.value) {
        return 'default';
    }

    return 'outline';
});

const lastSynced = computed(() =>
    date.formatMonthDayTime(props.error.last_synced_at),
);

const reconnectChannel = (): void => {
    startConnect(props.channel.platform, props.channel.id);
};

const isRetrying = ref(false);

const retrySync = (): void => {
    router.post(
        syncChannel.url(props.channel.id),
        { kind: props.error.kind },
        inboxWriteOptions(null, {
            onStart: () => {
                isRetrying.value = true;
            },
            onFinish: () => {
                isRetrying.value = false;
            },
        }),
    );
};

const dismissBanner = (): void => {
    emit('dismiss', props.channel, props.error);
};
</script>

<template>
    <InboxNotice
        :channel="channel"
        :test-id="`inbox-sync-error-${channel.id}`"
        :data-category="error.sync_error"
        :data-kind="error.kind"
    >
        <p
            class="font-medium text-foreground"
            :data-testid="`inbox-sync-error-title-${channel.id}`"
        >
            {{ $t(titleKey, { name }) }}
        </p>
        <p
            class="text-muted-foreground"
            :data-testid="`inbox-sync-error-description-${channel.id}`"
        >
            {{ $t(descriptionKey, { name, network, time: lastSynced }) }}
        </p>
        <template #actions>
            <Button
                variant="ghost"
                :data-testid="`inbox-sync-error-dismiss-${channel.id}`"
                @click="dismissBanner"
            >
                {{ $t('inbox.sync_error.not_now') }}
            </Button>
            <Button
                v-if="canReconnect"
                :variant="reconnectVariant"
                :data-testid="`inbox-sync-error-reconnect-${channel.id}`"
                @click="reconnectChannel"
            >
                {{ $t('inbox.reconnect.button') }}
            </Button>
            <Button
                v-if="canRetry"
                :loading="isRetrying"
                :data-testid="`inbox-sync-error-retry-${channel.id}`"
                @click="retrySync"
            >
                {{ $t('inbox.sync_error.try_again') }}
            </Button>
        </template>
    </InboxNotice>
</template>
