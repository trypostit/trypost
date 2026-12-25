<script setup lang="ts">
import { IconExternalLink } from '@tabler/icons-vue';

import XReadsBalanceNotice from '@/components/app/channels/XReadsBalanceNotice.vue';
import { Switch } from '@/components/ui/switch';
import { useUnfundedXReads } from '@/composables/app/channels/useUnfundedXReads';
import { useXAnalytics } from '@/composables/app/channels/useXAnalytics';
import { BALANCE_DOCS_URL } from '@/lib/app/docs';
import { xAnalyticsDescription } from '@/lib/app/xAnalyticsEstimate';
import type { XAnalyticsChannel, XAnalyticsEstimate } from '@/types/app/x-analytics';

const props = defineProps<{
    channel: XAnalyticsChannel;
    estimate: XAnalyticsEstimate;
    unfunded: boolean;
}>();

const { enabled, isSaving, setEnabled } = useXAnalytics(() => props.channel);

const unfundedXWallet = useUnfundedXReads(
    () => props.unfunded,
    () => enabled.value,
);

const toggleXAnalytics = (value: boolean): void => {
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
                {{ xAnalyticsDescription($t, 'channels.x_analytics.description', estimate) }}
                <a
                    :href="BALANCE_DOCS_URL"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex items-center gap-1 text-primary-text underline underline-offset-2 hover:text-primary-text-hover"
                    data-testid="x-analytics-learn-more"
                >
                    {{ $t('common.learn_more') }}
                    <IconExternalLink class="size-3.5" />
                </a>
            </p>
            <p
                v-if="!channel.can_toggle_x_analytics"
                class="mt-2 text-sm text-muted-foreground"
                data-testid="x-analytics-owner-only"
            >
                {{ $t('channels.x_analytics.owner_only') }}
            </p>
            <XReadsBalanceNotice
                v-if="unfundedXWallet"
                copy-group="channels.x_analytics.unfunded"
                test-id-prefix="x-analytics-unfunded"
                unfunded-prop="xReadsUnfunded"
                class="mt-2"
                :wallet="unfundedXWallet"
            />
        </div>

        <Switch
            v-if="channel.can_toggle_x_analytics"
            :model-value="enabled"
            :disabled="isSaving"
            :aria-label="$t('channels.x_analytics.title')"
            data-testid="x-analytics-toggle"
            @update:model-value="toggleXAnalytics"
        />
    </section>
</template>
