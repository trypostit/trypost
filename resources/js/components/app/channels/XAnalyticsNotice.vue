<script setup lang="ts">
import WarningLine from '@/components/app/WarningLine.vue';
import WarningLink from '@/components/app/WarningLink.vue';
import { useXAnalytics } from '@/composables/app/channels/useXAnalytics';
import { withXHistoryCost } from '@/lib/app/xAnalyticsEstimate';
import type { XAnalyticsChannel, XAnalyticsEstimate } from '@/types/app/x-analytics';

const props = defineProps<{
    channel: XAnalyticsChannel;
    estimate: XAnalyticsEstimate;
}>();

const { isSaving, enableAndReload } = useXAnalytics(() => props.channel);
</script>

<template>
    <WarningLine data-testid="x-analytics-notice">
        {{ withXHistoryCost($t, $t('channels.x_analytics.notice'), estimate.history) }}
        <WarningLink
            v-if="channel.can_toggle_x_analytics"
            :disabled="isSaving"
            data-testid="x-analytics-notice-enable"
            @click="enableAndReload"
        >
            {{ $t('channels.x_analytics.enable') }}
        </WarningLink>
        <span v-else data-testid="x-analytics-owner-only">
            {{ $t('channels.x_analytics.owner_only') }}
        </span>
    </WarningLine>
</template>
