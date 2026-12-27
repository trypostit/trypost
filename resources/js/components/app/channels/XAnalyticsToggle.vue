<script setup lang="ts">
import XChannelSwitch from '@/components/app/channels/XChannelSwitch.vue';
import { useXAnalytics } from '@/composables/app/channels/useXAnalytics';
import { xAnalyticsDescription } from '@/lib/app/xAnalyticsEstimate';
import type { XAnalyticsChannel, XAnalyticsEstimate } from '@/types/app/x-analytics';

const props = defineProps<{
    channel: XAnalyticsChannel;
    estimate: XAnalyticsEstimate;
    unfunded: boolean;
}>();

const { enabled, isSaving, setEnabled } = useXAnalytics(() => props.channel);

const toggleXAnalytics = (value: boolean): void => {
    void setEnabled(value);
};
</script>

<template>
    <XChannelSwitch
        copy-group="channels.x_analytics"
        test-id-prefix="x-analytics"
        section-test-id="x-analytics-setting"
        switch-test-id="x-analytics-toggle"
        unfunded-prop="xReadsUnfunded"
        :can-toggle="channel.can_toggle_x_analytics"
        :enabled="enabled"
        :is-saving="isSaving"
        :unfunded="unfunded"
        @update:enabled="toggleXAnalytics"
    >
        <template #description>
            {{ xAnalyticsDescription($t, 'channels.x_analytics.description', estimate) }}
        </template>
    </XChannelSwitch>
</template>
