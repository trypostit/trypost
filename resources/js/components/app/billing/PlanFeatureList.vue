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

const props = withDefaults(
    defineProps<{
        plan: PlanOption;
        spacious?: boolean;
    }>(),
    { spacious: false },
);

const scope = computed((): string => props.plan.slug);

const listClass = computed((): string => {
    if (props.spacious) {
        return 'flex flex-col gap-1 sm:gap-2.5';
    }

    return 'flex flex-col gap-1';
});

const iconSize = computed((): string => {
    if (props.spacious) {
        return 'mt-0.5 size-4 sm:size-5';
    }

    return 'mt-0.5 size-4';
});

const channelsKey = computed((): string => {
    if (props.plan.bills_extra_channels) {
        return 'billing.plans.features.channels_included';
    }

    return 'billing.plans.features.channels_capped';
});

const channelsTooltipKey = computed((): string => `${channelsKey.value}_tooltip`);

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
</script>

<template>
    <div
        class="flex flex-col gap-3"
        :data-testid="`plan-feature-list-${scope}`"
    >
        <p class="text-sm font-medium text-muted-foreground">
            {{ $t('billing.plans.everything_included') }}
        </p>

        <ul :class="listClass">
            <li
                :class="[
                    'flex items-start gap-2 text-foreground',
                    spacious
                        ? 'text-sm leading-5 sm:text-base sm:leading-6'
                        : 'text-sm leading-5',
                ]"
            >
                <IconWorld
                    :class="[
                        'shrink-0 text-muted-foreground',
                        iconSize,
                    ]"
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
                        :spacious="spacious"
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
                                :class="[
                                    'flex min-w-0 items-center gap-2 text-sm text-foreground',
                                    index === PLAN_NETWORKS.length - 1 &&
                                    PLAN_NETWORKS.length % 2 === 1
                                        ? 'col-span-2'
                                        : '',
                                ]"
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
                :class="[
                    'flex items-start gap-2 text-foreground',
                    spacious
                        ? 'text-sm leading-5 sm:text-base sm:leading-6'
                        : 'text-sm leading-5',
                ]"
            >
                <IconShare
                    :class="[
                        'shrink-0 text-muted-foreground',
                        iconSize,
                    ]"
                />
                <span class="inline-flex items-start gap-1.5">
                    <span :data-testid="`plan-feature-label-${scope}-channels`">{{
                        $t(channelsKey, channelsReplacements)
                    }}</span>
                    <PlanFeatureInfo
                        :label="
                            $t(channelsTooltipKey, channelsReplacements)
                        "
                        :testid="`plan-feature-info-${scope}-channels`"
                        :spacious="spacious"
                    />
                </span>
            </li>

            <li
                v-for="feature in SHARED_FEATURES"
                :key="feature.key"
                :class="[
                    'flex items-start gap-2 text-foreground',
                    spacious
                        ? 'text-sm leading-5 sm:text-base sm:leading-6'
                        : 'text-sm leading-5',
                ]"
            >
                <component
                    :is="feature.icon"
                    :class="[
                        'shrink-0 text-muted-foreground',
                        iconSize,
                    ]"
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
                        :spacious="spacious"
                    />
                </span>
            </li>

            <slot name="after" />
        </ul>
    </div>
</template>
