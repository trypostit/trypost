<script setup lang="ts">
import { IconChartBarOff } from '@tabler/icons-vue';

import EmptyState from '@/components/app/EmptyState.vue';
import { Button } from '@/components/ui/button';
import { useXAnalytics } from '@/composables/app/channels/useXAnalytics';
import { xAnalyticsDescription } from '@/lib/app/xAnalyticsEstimate';
import type { XAnalyticsChannel, XAnalyticsEstimate } from '@/types/app/x-analytics';

const props = defineProps<{
    channel: XAnalyticsChannel;
    estimate: XAnalyticsEstimate;
}>();

const { isSaving, enableAndReload } = useXAnalytics(() => props.channel);
</script>

<template>
    <EmptyState
        data-testid="x-analytics-empty"
        :icon="IconChartBarOff"
        :title="$t('channels.x_analytics.empty_title')"
        :description="xAnalyticsDescription($t, 'channels.x_analytics.empty_description', estimate)"
    >
        <template #action>
            <Button
                v-if="channel.can_toggle_x_analytics"
                :loading="isSaving"
                data-testid="x-analytics-enable"
                @click="enableAndReload"
            >
                {{ $t('channels.x_analytics.enable') }}
            </Button>
            <p
                v-else
                class="max-w-xs text-sm text-muted-foreground"
                data-testid="x-analytics-owner-only"
            >
                {{ $t('channels.x_analytics.owner_only') }}
            </p>
        </template>
    </EmptyState>
</template>
