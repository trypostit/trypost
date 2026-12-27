<script setup lang="ts">
import InboxReconnectBanner from '@/components/app/inbox/InboxReconnectBanner.vue';
import InboxSyncErrorBanner from '@/components/app/inbox/InboxSyncErrorBanner.vue';
import type {
    InboxChannel,
    InboxChannelNotice,
    InboxSyncError,
    InboxTab,
} from '@/types/app/inbox';

defineProps<{
    tab: InboxTab;
    notices: InboxChannelNotice[];
}>();

const emit = defineEmits<{
    dismiss: [channel: InboxChannel, error: InboxSyncError];
}>();

const isReconnectNotice = (
    notice: InboxChannelNotice,
): notice is Extract<InboxChannelNotice, { type: 'reconnect' }> => {
    return notice.type === 'reconnect';
};

const dismiss = (channel: InboxChannel, error: InboxSyncError): void => {
    emit('dismiss', channel, error);
};
</script>

<template>
    <div class="flex flex-col gap-2" data-testid="inbox-notices">
        <template v-for="notice in notices" :key="notice.channel.id">
            <InboxReconnectBanner
                v-if="isReconnectNotice(notice)"
                :channel="notice.channel"
                :reason="notice.reason"
            />
            <InboxSyncErrorBanner
                v-else
                :channel="notice.channel"
                :error="notice.error"
                :tab="tab"
                @dismiss="dismiss"
            />
        </template>
    </div>
</template>
