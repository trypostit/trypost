<script setup lang="ts">
import { computed } from 'vue';

import WarningLine from '@/components/app/WarningLine.vue';
import WarningLink from '@/components/app/WarningLink.vue';
import { useInboxReconnect } from '@/composables/app/inbox/useInboxReconnect';
import { useWorkspaceAbilities } from '@/composables/app/useWorkspaceAbilities';
import { inboxChannelLabel } from '@/lib/app/inbox/channels';
import type { InboxChannel } from '@/types/app/inbox';

const props = defineProps<{
    channel: InboxChannel;
}>();

const { canManageAccounts } = useWorkspaceAbilities();
const { reconnect } = useInboxReconnect();

const channelName = computed(() => inboxChannelLabel(props.channel));

const messageKey = computed((): string => {
    if (canManageAccounts.value) {
        return 'inbox.reconnect.reply';
    }

    return 'inbox.reconnect.reply_member';
});

const reconnectChannel = (): void => {
    reconnect(props.channel);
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
