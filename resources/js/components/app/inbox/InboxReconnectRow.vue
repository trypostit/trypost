<script setup lang="ts">
import InboxNoticeRow from '@/components/app/inbox/InboxNoticeRow.vue';
import { Button } from '@/components/ui/button';
import { useInboxReconnect } from '@/composables/app/inbox/useInboxReconnect';
import { useWorkspaceAbilities } from '@/composables/app/useWorkspaceAbilities';
import type { InboxChannel } from '@/types/app/inbox';

const props = defineProps<{
    channel: InboxChannel;
}>();

const { canManageAccounts } = useWorkspaceAbilities();
const { reconnect } = useInboxReconnect();

const reconnectChannel = (): void => {
    reconnect(props.channel);
};
</script>

<template>
    <InboxNoticeRow :channel="channel" data-type="reconnect">
        <template v-if="canManageAccounts" #actions>
            <Button
                variant="outline"
                size="sm"
                :data-testid="`inbox-reconnect-button-${channel.id}`"
                @click="reconnectChannel"
            >
                {{ $t('inbox.reconnect.button') }}
            </Button>
        </template>
    </InboxNoticeRow>
</template>
