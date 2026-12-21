<script setup lang="ts">
import {
    IconBulb,
    IconCalendarEvent,
    IconRefresh,
    IconSettingsAi,
    IconShare,
    IconSparkles,
    IconTrendingUp,
    IconUsers,
    IconWorld,
} from '@tabler/icons-vue';
import { computed, type Component } from 'vue';

import PlanFeatureInfo from '@/components/app/billing/PlanFeatureInfo.vue';
import PlatformLogo from '@/components/PlatformLogo.vue';
import { getPlatformLabel } from '@/composables/usePlatformLogo';
import type { PlanOption } from '@/types/app/plan';
import { Platform } from '@/types/platform';

interface PlanFeature {
    key: string;
    icon: Component;
}

const props = defineProps<{
    plan: PlanOption;
}>();

const scope = computed((): string => props.plan.slug);

const channelsReplacements = computed((): { count: string } => ({
    count: String(props.plan.included_channels),
}));

const PLAN_NETWORKS = [
    Platform.Instagram,
    Platform.Facebook,
    Platform.LinkedIn,
    Platform.X,
    Platform.TikTok,
    Platform.YouTube,
    Platform.Pinterest,
    Platform.Threads,
    Platform.Bluesky,
    Platform.Mastodon,
    Platform.Telegram,
    Platform.Discord,
    Platform.GoogleBusiness,
] as const;

/**
 * Labels stay as keys and resolve with `$t` in the template: the language JSON
 * loads asynchronously and `trans()` in a computed would cache the raw keys.
 */
const SHARED_FEATURES: PlanFeature[] = [
    { key: 'ideas', icon: IconBulb },
    { key: 'ai', icon: IconSparkles },
    { key: 'calendar', icon: IconCalendarEvent },
    { key: 'analytics', icon: IconTrendingUp },
    { key: 'mcp', icon: IconSettingsAi },
    { key: 'repurpose', icon: IconRefresh },
    { key: 'team', icon: IconUsers },
];

const networkItemClass = (index: number): string => {
    const lastAlone =
        index === PLAN_NETWORKS.length - 1 && PLAN_NETWORKS.length % 2 === 1;

    if (lastAlone) {
        return 'col-span-2 flex min-w-0 items-center gap-2 text-sm text-foreground';
    }

    return 'flex min-w-0 items-center gap-2 text-sm text-foreground';
};
</script>

<template>
    <div
        class="flex flex-col gap-3"
        :data-testid="`plan-feature-list-${scope}`"
    >
        <p class="text-sm font-medium text-muted-foreground">
            {{ $t('billing.plans.everything_included') }}
        </p>

        <ul class="flex flex-col gap-1 sm:gap-2.5">
            <li
                class="flex items-start gap-2 text-sm leading-5 text-foreground sm:text-base sm:leading-6"
            >
                <IconWorld
                    class="mt-0.5 size-4 shrink-0 text-muted-foreground sm:size-5"
                />
                <span class="inline-flex items-start gap-1.5">
                    <span
                        :data-testid="`plan-feature-label-${scope}-networks_all`"
                        >{{
                            $t('billing.plans.features.networks_all')
                        }}</span
                    >
                    <PlanFeatureInfo
                        :label="$t('billing.plans.features.networks_all_tooltip')"
                        :testid="`plan-networks-info-${scope}`"
                        content-class="w-80 max-w-none space-y-3 p-4"
                    >
                        <p class="font-medium text-foreground">
                            {{ $t('billing.plans.features.networks_all_tooltip') }}
                        </p>
                        <ul
                            class="grid grid-cols-2 gap-x-4 gap-y-2.5"
                            :data-testid="`plan-networks-${scope}`"
                        >
                            <li
                                v-for="(network, index) in PLAN_NETWORKS"
                                :key="network"
                                :class="networkItemClass(index)"
                            >
                                <PlatformLogo
                                    :platform="network"
                                    size="xs"
                                    :title="null"
                                />
                                <span class="truncate">
                                    {{ getPlatformLabel(network) }}
                                </span>
                            </li>
                        </ul>
                    </PlanFeatureInfo>
                </span>
            </li>

            <li
                class="flex items-start gap-2 text-sm leading-5 text-foreground sm:text-base sm:leading-6"
            >
                <IconShare
                    class="mt-0.5 size-4 shrink-0 text-muted-foreground sm:size-5"
                />
                <span class="inline-flex items-start gap-1.5">
                    <span :data-testid="`plan-feature-label-${scope}-channels`">{{
                        $t('billing.plans.features.channels_included', channelsReplacements)
                    }}</span>
                    <PlanFeatureInfo
                        :label="
                            $t('billing.plans.features.channels_included_tooltip', channelsReplacements)
                        "
                        :testid="`plan-feature-info-${scope}-channels`"
                    />
                </span>
            </li>

            <li
                v-for="feature in SHARED_FEATURES"
                :key="feature.key"
                class="flex items-start gap-2 text-sm leading-5 text-foreground sm:text-base sm:leading-6"
            >
                <component
                    :is="feature.icon"
                    class="mt-0.5 size-4 shrink-0 text-muted-foreground sm:size-5"
                />
                <span class="inline-flex items-start gap-1.5">
                    <span
                        :data-testid="`plan-feature-label-${scope}-${feature.key}`"
                        >{{
                            $t(`billing.plans.features.${feature.key}`)
                        }}</span
                    >
                    <PlanFeatureInfo
                        :label="$t(`billing.plans.features.${feature.key}_tooltip`)"
                        :testid="`plan-feature-info-${scope}-${feature.key}`"
                    />
                </span>
            </li>

            <slot name="after" />
        </ul>
    </div>
</template>
