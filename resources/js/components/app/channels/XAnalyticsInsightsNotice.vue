<script setup lang="ts">
import { router } from '@inertiajs/vue3';

import WarningLine from '@/components/app/WarningLine.vue';
import WarningLink from '@/components/app/WarningLink.vue';
import { useXAnalytics } from '@/composables/app/channels/useXAnalytics';
import type { XAnalyticsChannel } from '@/types/app/x-analytics';

const props = defineProps<{ channel: XAnalyticsChannel }>();

const { saving, setEnabled } = useXAnalytics(() => props.channel.id, false);

const enable = async (): Promise<void> => {
    if (await setEnabled(true)) {
        router.reload();
    }
};
</script>

<template>
    <WarningLine data-testid="x-analytics-notice">
        {{ $t('channels.x_analytics.notice') }}
        <WarningLink
            v-if="channel.can_toggle_x_analytics"
            :disabled="saving"
            data-testid="x-analytics-enable"
            @click="enable"
        >
            {{ $t('channels.x_analytics.enable') }}
        </WarningLink>
        <span v-else data-testid="x-analytics-owner-only">
            {{ $t('channels.x_analytics.owner_only') }}
        </span>
    </WarningLine>
</template>
