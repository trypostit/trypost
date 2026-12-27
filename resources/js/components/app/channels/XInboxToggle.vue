<script setup lang="ts">
import XReadsSetting from '@/components/app/channels/XReadsSetting.vue';
import { useXInbox } from '@/composables/app/channels/useXInbox';
import type { XInboxChannel } from '@/types/app/x-inbox';

const props = defineProps<{
    channel: XInboxChannel;
    unfunded: boolean;
}>();

const { enabled, isSaving, setEnabled } = useXInbox(() => props.channel);

const toggleXInbox = (value: boolean): void => {
    void setEnabled(value);
};
</script>

<template>
    <XReadsSetting
        copy-group="channels.x_inbox"
        test-id-prefix="x-inbox"
        section-test-id="x-inbox-toggle"
        switch-test-id="x-inbox-toggle-switch"
        unfunded-prop="xInboxReadsUnfunded"
        :can-toggle="channel.can_toggle_x_inbox"
        :enabled="enabled"
        :is-saving="isSaving"
        :unfunded="unfunded"
        @update:enabled="toggleXInbox"
    >
        <template #description>
            {{ $t('channels.x_inbox.description') }}
        </template>
    </XReadsSetting>
</template>
