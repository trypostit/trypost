<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

import WarningLine from '@/components/app/WarningLine.vue';
import WarningLink from '@/components/app/WarningLink.vue';
import { useNetworkConnect } from '@/composables/app/useNetworkConnect';
import { useWorkspaceAbilities } from '@/composables/app/useWorkspaceAbilities';
import { inboxChannelName } from '@/lib/app/inbox/channels';
import type { InboxChannel } from '@/types/app/inbox';
import type { AvailablePlatform } from '@/types/app/social-account';

const props = defineProps<{
    channel: InboxChannel;
}>();

const page = usePage();
const { canManageAccounts } = useWorkspaceAbilities();
const { startConnect } = useNetworkConnect(
    () => (page.props.connectablePlatforms as AvailablePlatform[]) ?? [],
);

const channelName = computed(() => inboxChannelName(props.channel));

const messageKey = computed((): string => {
    if (canManageAccounts.value) {
        return 'inbox.reconnect.reply';
    }

    return 'inbox.reconnect.reply_member';
});

const reconnectChannel = (): void => {
    startConnect(props.channel.platform, props.channel.id);
};
</script>

<template>
    <WarningLine data-testid="inbox-reply-reconnect">
        {{ $t(messageKey, { name: channelName }) }}
        <WarningLink
            v-if="canManageAccounts"
            data-testid="inbox-reply-reconnect-button"
            @click="reconnectChannel"
        >
            {{ $t('inbox.reconnect.button') }}
        </WarningLink>
    </WarningLine>
</template>
