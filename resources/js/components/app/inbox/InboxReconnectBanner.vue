<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

import InboxNotice from '@/components/app/inbox/InboxNotice.vue';
import { Button } from '@/components/ui/button';
import { useNetworkConnect } from '@/composables/app/useNetworkConnect';
import { useWorkspaceAbilities } from '@/composables/app/useWorkspaceAbilities';
import { inboxChannelName } from '@/lib/app/inbox/channels';
import type { InboxChannel, InboxReconnectReason } from '@/types/app/inbox';
import type { AvailablePlatform } from '@/types/app/social-account';
import { Platform } from '@/types/platform';

const props = defineProps<{
    channel: InboxChannel;
    reason: InboxReconnectReason;
}>();

const channelName = computed(() => inboxChannelName(props.channel));

const messagesDescriptionKey = computed((): string => {
    if (props.channel.platform === Platform.Bluesky) {
        return 'inbox.reconnect.bluesky_message_access_description';
    }

    return 'inbox.reconnect.message_access_description';
});

const titleKey = computed((): string => {
    if (props.reason === 'message_access') {
        return 'inbox.reconnect.message_access_title';
    }

    if (props.reason === 'mentions') {
        return 'inbox.mentions.reconnect_title';
    }

    return 'inbox.reconnect.title';
});

/** What reconnecting brings back, said to the admin who can do it. */
const descriptionKey = computed((): string => {
    if (props.reason === 'message_access') {
        return messagesDescriptionKey.value;
    }

    if (props.reason === 'mentions') {
        return 'inbox.mentions.reconnect_description';
    }

    if (props.reason === 'messages') {
        return 'inbox.reconnect.description_direct_messages';
    }

    return 'inbox.reconnect.description';
});

const descriptionTestId = computed((): string => {
    if (props.reason === 'message_access') {
        return `inbox-reconnect-messages-${props.channel.id}`;
    }

    return `inbox-reconnect-description-${props.channel.id}`;
});

const page = usePage();
const { canManageAccounts } = useWorkspaceAbilities();
const { startConnect } = useNetworkConnect(
    () => (page.props.connectablePlatforms as AvailablePlatform[]) ?? [],
);

const reconnectChannel = (): void => {
    startConnect(props.channel.platform, props.channel.id);
};
</script>

<template>
    <InboxNotice :channel="channel" :test-id="`inbox-reconnect-${channel.id}`">
        <p
            class="font-medium text-foreground"
            :data-testid="`inbox-reconnect-title-${channel.id}`"
        >
            {{ $t(titleKey, { name: channelName }) }}
        </p>
        <template v-if="canManageAccounts">
            <p class="text-muted-foreground" :data-testid="descriptionTestId">
                {{ $t(descriptionKey) }}
            </p>
        </template>
        <p v-else class="text-muted-foreground">
            {{ $t('inbox.reconnect.member_description') }}
        </p>
        <template v-if="canManageAccounts" #actions>
            <Button
                variant="outline"
                :data-testid="`inbox-reconnect-button-${channel.id}`"
                @click="reconnectChannel"
            >
                {{ $t('inbox.reconnect.button') }}
            </Button>
        </template>
    </InboxNotice>
</template>
