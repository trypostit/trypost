<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { IconX } from '@tabler/icons-vue';
import { computed, ref } from 'vue';

import InboxNoticeRow from '@/components/app/inbox/InboxNoticeRow.vue';
import { Button } from '@/components/ui/button';
import { useInboxReconnect } from '@/composables/app/inbox/useInboxReconnect';
import { useWorkspaceAbilities } from '@/composables/app/useWorkspaceAbilities';
import { getPlatformLabel } from '@/composables/usePlatformLogo';
import { inboxWriteOptions } from '@/lib/app/inbox/reload';
import { store as syncChannel } from '@/routes/app/inbox/channel-sync';
import type {
    InboxChannel,
    InboxSyncError,
    InboxSyncErrorCategory,
} from '@/types/app/inbox';
import { Platform } from '@/types/platform';

const props = defineProps<{
    channel: InboxChannel;
    error: InboxSyncError;
}>();

const emit = defineEmits<{
    dismiss: [channel: InboxChannel, error: InboxSyncError];
}>();

const INSTAGRAM_PLATFORMS: string[] = [
    Platform.Instagram,
    Platform.InstagramFacebook,
];

const NEXT_STEP_KEYS: Record<InboxSyncErrorCategory, string> = {
    messages_unavailable: 'inbox.sync_error.messages_unavailable_description',
    permission_missing: 'inbox.sync_error.permission_description',
    failing: 'inbox.sync_error.failing_description',
};

const MEMBER_NEXT_STEP_KEYS: Record<InboxSyncErrorCategory, string> = {
    messages_unavailable: 'inbox.sync_error.messages_unavailable_member',
    permission_missing: 'inbox.sync_error.permission_member',
    failing: 'inbox.sync_error.failing_member',
};

const { canManageAccounts, canPublishDirectly } = useWorkspaceAbilities();
const { reconnect } = useInboxReconnect();

const reasonKey = computed(
    () => `inbox.notices.reasons.${props.error.sync_error}`,
);

const isMessagesUnavailable = computed(
    () => props.error.sync_error === 'messages_unavailable',
);

const isPermissionMissing = computed(
    () => props.error.sync_error === 'permission_missing',
);

/** Instagram only shares messages once the account turns it on in the app, so the row says where. */
const showsInstagramHowTo = computed((): boolean => {
    if (!isMessagesUnavailable.value) {
        return false;
    }

    return INSTAGRAM_PLATFORMS.includes(props.channel.platform);
});

const nextStepKey = computed((): string | null => {
    if (showsInstagramHowTo.value) {
        return null;
    }

    if (canManageAccounts.value) {
        return NEXT_STEP_KEYS[props.error.sync_error];
    }

    return MEMBER_NEXT_STEP_KEYS[props.error.sync_error];
});

const networkName = computed(() => getPlatformLabel(props.channel.platform));

/** Messages turned off on the network come back from its settings, not from reconnecting. */
const canReconnect = computed((): boolean => {
    if (!canManageAccounts.value) {
        return false;
    }

    return !isMessagesUnavailable.value;
});

/** A missing permission is fixed only by reconnecting, so trying again is not offered. */
const canRetry = computed((): boolean => {
    if (!canPublishDirectly.value) {
        return false;
    }

    return !isPermissionMissing.value;
});

const reconnectChannel = (): void => {
    reconnect(props.channel);
};

const isRetrying = ref(false);

const retrySync = (): void => {
    router.post(
        syncChannel.url(props.channel.id),
        { kind: props.error.kind },
        inboxWriteOptions({
            onStart: () => {
                isRetrying.value = true;
            },
            onFinish: () => {
                isRetrying.value = false;
            },
        }),
    );
};

const dismissNotice = (): void => {
    emit('dismiss', props.channel, props.error);
};
</script>

<template>
    <InboxNoticeRow
        :channel="channel"
        data-type="sync_error"
        :data-category="error.sync_error"
        :data-kind="error.kind"
    >
        <p
            class="truncate text-xs text-muted-foreground"
            :data-testid="`inbox-sync-error-reason-${channel.id}`"
        >
            {{ $t(reasonKey) }}
        </p>
        <p
            v-if="nextStepKey"
            class="mt-0.5 text-xs text-muted-foreground"
            :data-testid="`inbox-sync-error-next-step-${channel.id}`"
        >
            {{ $t(nextStepKey, { network: networkName }) }}
        </p>
        <p
            v-if="showsInstagramHowTo"
            class="mt-0.5 text-xs text-muted-foreground"
            :data-testid="`inbox-sync-error-how-to-${channel.id}`"
        >
            {{ $t('inbox.sync_error.messages_unavailable_instagram') }}
        </p>
        <template #actions>
            <Button
                v-if="canReconnect"
                variant="outline"
                size="sm"
                :data-testid="`inbox-sync-error-reconnect-${channel.id}`"
                @click="reconnectChannel"
            >
                {{ $t('inbox.reconnect.button') }}
            </Button>
            <Button
                v-if="canRetry"
                variant="outline"
                size="sm"
                :loading="isRetrying"
                :data-testid="`inbox-sync-error-retry-${channel.id}`"
                @click="retrySync"
            >
                {{ $t('inbox.sync_error.try_again') }}
            </Button>
            <Button
                variant="ghost"
                size="icon-sm"
                :aria-label="$t('inbox.sync_error.not_now')"
                :title="$t('inbox.sync_error.not_now')"
                :data-testid="`inbox-sync-error-dismiss-${channel.id}`"
                @click="dismissNotice"
            >
                <IconX />
            </Button>
        </template>
    </InboxNoticeRow>
</template>
