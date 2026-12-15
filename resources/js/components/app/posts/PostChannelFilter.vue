<script setup lang="ts">
import { IconChartBarOff, IconLayoutGrid, IconPlus } from '@tabler/icons-vue';
import { computed } from 'vue';

import ChannelAvatar from '@/components/app/ChannelAvatar.vue';
import FilterEmptyState from '@/components/app/FilterEmptyState.vue';
import MultiSelectFilter from '@/components/MultiSelectFilter.vue';
import { Button } from '@/components/ui/button';
import { useConnectChannelDialog } from '@/composables/app/useConnectChannelDialog';
import { useWorkspaceAbilities } from '@/composables/app/useWorkspaceAbilities';
import { getPlatformLabel } from '@/composables/usePlatformLogo';
import { insights } from '@/routes/app/channels';
import type { MultiSelectOption } from '@/types/multi-select';
import type { SocialAccountStatusValue } from '@/types/social-account-status';

interface Channel {
    id: string;
    platform: string;
    display_label: string;
    username: string | null;
    avatar_url: string | null;
    status?: SocialAccountStatusValue | null;
    insights_off?: boolean;
}

const props = withDefaults(
    defineProps<{
        channels: Channel[];
        testId?: string;
        /** Opens as a bottom sheet on phones instead of a popover. */
        sheetBelowSm?: boolean;
    }>(),
    { testId: 'posts-channel', sheetBelowSm: false },
);
const selectedIds = defineModel<string[]>({ required: true });

const insightsPageOf = (channel: Channel): string | undefined => {
    if (!channel.insights_off) {
        return undefined;
    }

    return insights.url(channel.id);
};

const options = computed((): MultiSelectOption[] =>
    props.channels.map((channel) => ({
        id: channel.id,
        label: channel.display_label,
        searchText: `${channel.display_label} ${channel.username ?? ''} ${getPlatformLabel(channel.platform)}`,
        ariaLabel: `${channel.display_label} (${getPlatformLabel(channel.platform)})`,
        href: insightsPageOf(channel),
    })),
);

const channelsById = computed(
    () => new Map(props.channels.map((channel) => [channel.id, channel])),
);

const channelFor = (id: string): Channel => channelsById.value.get(id)!;

const isInsightsOff = (id: string): boolean =>
    channelFor(id).insights_off === true;

const optionNameClass = (id: string): string => {
    if (isInsightsOff(id)) {
        return 'opacity-50';
    }

    return '';
};

const { canManageAccounts } = useWorkspaceAbilities();
const { open: openConnectDialog } = useConnectChannelDialog();
</script>

<template>
    <MultiSelectFilter
        v-model="selectedIds"
        :options="options"
        :label="$t('posts.filter_by_channel')"
        :search-placeholder="$t('posts.channel_search_placeholder')"
        :empty-message="$t('posts.no_channels')"
        :select-all-label="$t('posts.composer.select_all')"
        :deselect-all-label="$t('posts.composer.deselect_all')"
        :test-id="testId"
        content-class="w-96"
        icon-only-on-mobile
        :sheet-below-sm="sheetBelowSm"
    >
        <template #icon>
            <IconLayoutGrid class="size-4" />
        </template>
        <template #option="{ option }">
            <span class="flex w-full min-w-0 items-center gap-3">
                <span
                    class="flex min-w-0 items-center gap-3"
                    :class="optionNameClass(option.id)"
                >
                    <ChannelAvatar
                        :status="channelFor(option.id).status"
                        :account-id="channelFor(option.id).id"
                        :platform="channelFor(option.id).platform"
                        :src="channelFor(option.id).avatar_url"
                        :name="option.label"
                        ring="popover"
                    />
                    <span class="min-w-0 truncate">{{ option.label }}</span>
                </span>
                <IconChartBarOff
                    v-if="isInsightsOff(option.id)"
                    class="ml-auto size-4 shrink-0 text-muted-foreground"
                    :title="$t('analytics.dashboard.channel_insights_off')"
                    :aria-label="$t('analytics.dashboard.channel_insights_off')"
                    role="img"
                    :data-testid="`${testId}-insights-off-${option.id}`"
                />
            </span>
        </template>
        <template v-if="channels.length === 0" #empty>
            <FilterEmptyState
                :icon="IconLayoutGrid"
                :title="$t('posts.no_channels')"
                :test-id="`${testId}-empty`"
            >
                <Button
                    v-if="canManageAccounts"
                    type="button"
                    size="sm"
                    :data-testid="`${testId}-connect`"
                    @click="openConnectDialog()"
                >
                    <IconPlus class="size-4" />
                    {{ $t('channels.connect') }}
                </Button>
            </FilterEmptyState>
        </template>
    </MultiSelectFilter>
</template>
