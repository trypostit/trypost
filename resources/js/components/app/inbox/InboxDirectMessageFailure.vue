<script setup lang="ts">
import { computed } from 'vue';

import { Button } from '@/components/ui/button';
import { useInboxReplies } from '@/composables/app/inbox/useInboxReplies';
import { getPlatformLabel } from '@/composables/usePlatformLogo';
import { filled } from '@/lib/helpers';
import type { InboxDirectMessage } from '@/types/app/inbox';
import type { PlatformValue } from '@/types/platform';
import type { Translate } from '@/types/translate';

const props = defineProps<{
    message: InboxDirectMessage;
    platform: PlatformValue;
    canRetry: boolean;
}>();

const { retry, isSending, errorFor } = useInboxReplies();

const isRetrying = computed(() => isSending(props.message.id));

const failureReason = (translate: Translate): string => {
    const retryError = errorFor(props.message.id);

    if (filled(retryError)) {
        return retryError;
    }

    if (filled(props.message.delivery_error)) {
        return props.message.delivery_error;
    }

    return translate('inbox.direct_messages.failed', {
        network: getPlatformLabel(props.platform),
    });
};

const retryMessage = (): void => {
    retry(props.message.id);
};
</script>

<template>
    <div
        class="flex flex-wrap items-center gap-2 text-xs leading-4.5 text-destructive-text"
        data-testid="inbox-direct-message-failed"
    >
        <span data-testid="inbox-direct-message-failed-reason">{{
            failureReason($t)
        }}</span>
        <Button
            v-if="canRetry"
            variant="outline"
            size="sm"
            :loading="isRetrying"
            data-testid="inbox-direct-message-retry"
            @click="retryMessage"
        >
            {{ $t('inbox.message.try_again') }}
        </Button>
    </div>
</template>
