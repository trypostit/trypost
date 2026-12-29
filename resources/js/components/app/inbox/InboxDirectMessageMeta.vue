<script setup lang="ts">
import { IconLoader } from '@tabler/icons-vue';
import { computed } from 'vue';

import date from '@/date';
import { isOutbound } from '@/lib/app/inbox/threads';
import {
    InboxDeliveryStatus,
    type InboxDirectMessage,
} from '@/types/app/inbox';

const props = defineProps<{
    message: InboxDirectMessage;
}>();

const isSending = computed(
    () => props.message.delivery_status === InboxDeliveryStatus.Sending,
);

const sentByName = computed((): string | null => {
    if (!isOutbound(props.message)) {
        return null;
    }

    return props.message.sent_by?.name ?? null;
});
</script>

<template>
    <span
        class="mt-1 flex items-center gap-1 text-xs leading-4.5 text-muted-foreground"
        data-testid="inbox-direct-message-meta"
    >
        <IconLoader
            v-if="isSending"
            class="size-3.5 animate-spin"
            :aria-label="$t('inbox.message.sending')"
            data-testid="inbox-direct-message-sending"
        />
        <time
            v-if="message.platform_created_at"
            :datetime="message.platform_created_at"
            data-testid="inbox-direct-message-time"
            >{{ date.formatTime(message.platform_created_at) }}</time
        >
        <span v-if="sentByName"
            >·
            {{
                $t('inbox.direct_messages.sent_by', {
                    name: sentByName,
                })
            }}</span
        >
    </span>
</template>
