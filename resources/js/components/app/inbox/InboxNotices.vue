<script setup lang="ts">
import InboxReconnectBanner from '@/components/app/inbox/InboxReconnectBanner.vue';
import InboxSyncErrorBanner from '@/components/app/inbox/InboxSyncErrorBanner.vue';
import type { InboxChannel, InboxSyncError, InboxTab } from '@/types/app/inbox';

defineProps<{
    tab: InboxTab;
    withoutAccess: InboxChannel[];
    withoutMentionAccess: InboxChannel[];
    withoutMessageAccess: InboxChannel[];
    syncErrors: { channel: InboxChannel; error: InboxSyncError }[];
}>();

const emit = defineEmits<{
    dismiss: [channel: InboxChannel, error: InboxSyncError];
}>();

const dismiss = (channel: InboxChannel, error: InboxSyncError): void => {
    emit('dismiss', channel, error);
};
</script>

<template>
    <div class="flex flex-col gap-2" data-testid="inbox-notices">
        <InboxReconnectBanner
            v-for="channel in withoutAccess"
            :key="channel.id"
            :channel="channel"
            :reason="tab"
        />
        <InboxReconnectBanner
            v-for="channel in withoutMentionAccess"
            :key="`mentions-${channel.id}`"
            :channel="channel"
            reason="mentions"
        />
        <InboxReconnectBanner
            v-for="channel in withoutMessageAccess"
            :key="`messages-${channel.id}`"
            :channel="channel"
            reason="message_access"
        />
        <InboxSyncErrorBanner
            v-for="{ channel, error } in syncErrors"
            :key="`sync-${channel.id}-${error.kind}`"
            :channel="channel"
            :error="error"
            :tab="tab"
            @dismiss="dismiss"
        />
    </div>
</template>
