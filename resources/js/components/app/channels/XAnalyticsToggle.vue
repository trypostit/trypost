<script setup lang="ts">
import { Switch } from '@/components/ui/switch';
import { useXAnalytics } from '@/composables/app/channels/useXAnalytics';
import type { XAnalyticsChannel, XAnalyticsEstimate } from '@/types/app/x-analytics';

const props = defineProps<{
    channel: XAnalyticsChannel;
    estimate: XAnalyticsEstimate;
}>();

const { enabled, saving, setEnabled } = useXAnalytics(
    () => props.channel.id,
    props.channel.x_analytics_enabled === true,
);

const change = (value: boolean): void => {
    void setEnabled(value);
};
</script>

<template>
    <section
        class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between"
        data-testid="x-analytics-setting"
    >
        <div class="min-w-0 md:max-w-[707px]">
            <h2 class="text-base leading-5 font-emphasis text-foreground">
                {{ $t('channels.x_analytics.title') }}
            </h2>
            <p
                class="text-sm text-muted-foreground"
                data-testid="x-analytics-description"
            >
                {{ $t('channels.x_analytics.description', estimate) }}
            </p>
            <p
                v-if="!channel.can_toggle_x_analytics"
                class="mt-2 text-sm text-muted-foreground"
                data-testid="x-analytics-owner-only"
            >
                {{ $t('channels.x_analytics.owner_only') }}
            </p>
        </div>

        <Switch
            v-if="channel.can_toggle_x_analytics"
            :model-value="enabled"
            :disabled="saving"
            :aria-label="$t('channels.x_analytics.title')"
            data-testid="x-analytics-toggle"
            @update:model-value="change"
        />
    </section>
</template>
