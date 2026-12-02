<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import { IconPlus, IconSearch, IconSettings } from '@tabler/icons-vue';
import { unrefElement, useInfiniteScroll } from '@vueuse/core';
import { computed, ref, useTemplateRef } from 'vue';

import ChannelAvatar from '@/components/app/ChannelAvatar.vue';
import NavChannelItem from '@/components/app/NavChannelItem.vue';
import PlatformBrandIcon from '@/components/PlatformBrandIcon.vue';
import { Kbd, KbdGroup } from '@/components/ui/kbd';
import {
    SidebarGroup,
    SidebarGroupAction,
    SidebarGroupLabel,
    SidebarMenuItem,
    useSidebar,
} from '@/components/ui/sidebar';
import {
    Tooltip,
    TooltipContent,
    TooltipTrigger,
} from '@/components/ui/tooltip';
import { useActiveChannel } from '@/composables/app/useActiveChannel';
import { orderChannels, useChannelOrder } from '@/composables/app/useChannelOrder';
import { useCommandPalette } from '@/composables/app/useCommandPalette';
import { useConnectChannelDialog } from '@/composables/app/useConnectChannelDialog';
import { useNetworkConnect } from '@/composables/app/useNetworkConnect';
import { useWorkspaceAbilities } from '@/composables/app/useWorkspaceAbilities';
import { getPlatformLabel } from '@/composables/usePlatformLogo';
import { filled } from '@/lib/helpers';
import { channels as channelsSettings } from '@/routes/app/workspace';
import { channelName, type SidebarChannel } from '@/types/app/channel';
import type { AvailablePlatform } from '@/types/app/social-account';

const CHANNELS_PER_PAGE = 25;
const SUGGESTED_PLATFORMS = ['instagram', 'tiktok', 'linkedin'];
const IS_MAC = /Mac|iPhone|iPad/.test(navigator.platform);
const SEARCH_SHORTCUT = IS_MAC ? 'Meta+K' : 'Control+K';
const SEARCH_MODIFIER_KEY = IS_MAC ? '⌘' : 'Ctrl';

const headerActionClass =
    'static size-6 text-muted-foreground hover:bg-sidebar-action-hover hover:text-muted-foreground active:translate-y-[0.5px] transition-[background-color] duration-150 ease-out motion-reduce:transition-none [&>svg]:size-4';

const page = usePage();
const { canManageAccounts } = useWorkspaceAbilities();
const { isActiveChannel } = useActiveChannel();
const { open: openConnectDialog } = useConnectChannelDialog();
const { open: openCommandPalette } = useCommandPalette();
const { state: sidebarState, isMobile: sidebarIsMobile } = useSidebar();

const channels = computed<SidebarChannel[]>(() =>
    orderChannels((page.props.channels as SidebarChannel[]) ?? []),
);
const hasChannels = computed(() => filled(channels.value));
const connectablePlatforms = computed(
    () => (page.props.connectablePlatforms as AvailablePlatform[]) ?? [],
);
const suggestedPlatforms = computed(() =>
    SUGGESTED_PLATFORMS.filter((platform) =>
        connectablePlatforms.value.some((connectable) => connectable.value === platform),
    ),
);
const { startConnect } = useNetworkConnect(() => connectablePlatforms.value);

const isCollapsedRail = computed(
    () => sidebarState.value === 'collapsed' && !sidebarIsMobile.value,
);
const initialShownCount = (): number => {
    const position = channels.value.findIndex((channel) => isActiveChannel(channel.id));

    if (position === -1) {
        return CHANNELS_PER_PAGE;
    }

    return (Math.floor(position / CHANNELS_PER_PAGE) + 1) * CHANNELS_PER_PAGE;
};

const shownCount = ref(initialShownCount());
const shownChannels = computed(() => channels.value.slice(0, shownCount.value));
const hasHiddenChannels = computed(() => shownCount.value < channels.value.length);

const showMoreChannels = (): void => {
    shownCount.value += CHANNELS_PER_PAGE;
};

const channelList = useTemplateRef('channelList');

useInfiniteScroll(computed(() => unrefElement(channelList)), showMoreChannels, {
    distance: 200,
    canLoadMore: () => hasHiddenChannels.value,
});

const { vSortableChannel, vSortableChannelList, onHandleKeydown, dragPreview } =
    useChannelOrder({
        list: 'sidebar',
        order: () => channels.value.map((channel) => channel.id),
    });
const reorderable = computed(
    () => canManageAccounts.value && channels.value.length > 1,
);
const isDragged = (channel: SidebarChannel): boolean =>
    channel.id === dragPreview.value?.channelId;

const draggedChannel = computed(
    () => channels.value.find(isDragged) ?? null,
);
const placeholderStyle = computed(() => ({
    height: `${dragPreview.value?.height ?? 0}px`,
}));

type ChannelListEntry =
    | { key: string; channel: SidebarChannel }
    | { key: 'placeholder'; channel: null };

const listEntries = computed<ChannelListEntry[]>(() => {
    const entries: ChannelListEntry[] = shownChannels.value.map((channel) => ({
        key: channel.id,
        channel,
    }));
    const preview = dragPreview.value;

    if (!preview) {
        return entries;
    }

    const anchor = shownChannels.value.filter((channel) => !isDragged(channel))[
        preview.index
    ];
    const position = anchor ? shownChannels.value.indexOf(anchor) : entries.length;

    entries.splice(position, 0, { key: 'placeholder', channel: null });

    return entries;
});

const sortableId = (channel: SidebarChannel): string | null => {
    if (!reorderable.value) {
        return null;
    }

    return channel.id;
};

type Translate = (key: string, replacements?: Record<string, string>) => string;

const connectLabel = (t: Translate, platform: string): string =>
    t('channels.details.connect', { network: getPlatformLabel(platform) });

const reconnect = (channel: SidebarChannel): void => {
    startConnect(channel.platform, channel.id);
};
</script>

<template>
    <SidebarGroup
        class="group/channels min-h-0 flex-1 px-4 pt-4 pb-0 group-data-[collapsible=icon]:px-2.5"
        data-testid="sidebar-channels"
    >
        <div class="relative">
            <SidebarGroupLabel
                class="group-data-[collapsible=icon]:hidden"
                data-testid="sidebar-channels-label"
            >
                <template v-if="hasChannels"
                    >{{ $t('sidebar.channels') }} · {{ channels.length }}</template
                >
                <template v-else-if="canManageAccounts">{{
                    $t('sidebar.connect_channels')
                }}</template>
                <template v-else>{{ $t('sidebar.channels') }}</template>
            </SidebarGroupLabel>
            <div
                :class="[
                    'absolute top-1 right-0 flex items-center gap-1 transition-opacity duration-(--motion-duration-sidebar-toggle) ease-(--motion-easing-sidebar-toggle) group-data-[collapsible=icon]:hidden',
                    {
                        'focus-within:opacity-100 md:opacity-0 md:group-hover:opacity-100':
                            hasChannels,
                    },
                ]"
                data-testid="sidebar-channels-actions"
            >
                <Tooltip>
                    <TooltipTrigger as-child>
                        <SidebarGroupAction
                            :class="['rounded-lg', headerActionClass]"
                            :aria-label="$t('sidebar.search_channels')"
                            :aria-keyshortcuts="SEARCH_SHORTCUT"
                            data-testid="sidebar-channels-search"
                            @click="openCommandPalette()"
                        >
                            <IconSearch />
                        </SidebarGroupAction>
                    </TooltipTrigger>
                    <TooltipContent
                        side="top"
                        class="flex items-center gap-2"
                        data-testid="sidebar-channels-search-tooltip"
                    >
                        {{ $t('sidebar.search_channels') }}
                        <KbdGroup data-testid="sidebar-channels-search-shortcut">
                            <Kbd>{{ SEARCH_MODIFIER_KEY }}</Kbd>
                            <Kbd>K</Kbd>
                        </KbdGroup>
                    </TooltipContent>
                </Tooltip>
                <Tooltip v-if="canManageAccounts">
                    <TooltipTrigger as-child>
                        <SidebarGroupAction
                            as-child
                            :class="['rounded-md', headerActionClass]"
                        >
                            <Link
                                :href="channelsSettings.url()"
                                :aria-label="$t('channels.manage')"
                                data-testid="sidebar-channels-settings"
                            >
                                <IconSettings />
                            </Link>
                        </SidebarGroupAction>
                    </TooltipTrigger>
                    <TooltipContent
                        side="top"
                        data-testid="sidebar-channels-settings-tooltip"
                    >
                        {{ $t('channels.manage') }}
                    </TooltipContent>
                </Tooltip>
                <Tooltip v-if="canManageAccounts">
                    <TooltipTrigger as-child>
                        <SidebarGroupAction
                            :class="['rounded-lg', headerActionClass]"
                            :aria-label="$t('channels.connect')"
                            data-testid="sidebar-channels-connect"
                            @click="openConnectDialog()"
                        >
                            <IconPlus />
                        </SidebarGroupAction>
                    </TooltipTrigger>
                    <TooltipContent
                        side="top"
                        data-testid="sidebar-channels-connect-tooltip"
                    >
                        {{ $t('channels.connect') }}
                    </TooltipContent>
                </Tooltip>
            </div>
        </div>
        <div
            aria-hidden="true"
            class="mb-4 hidden h-px bg-sidebar-border group-data-[collapsible=icon]:block"
        />

        <TransitionGroup
            ref="channelList"
            v-sortable-channel-list="reorderable"
            tag="ul"
            move-class="transition-transform duration-200 ease-out motion-reduce:transition-none"
            data-slot="sidebar-menu"
            data-sidebar="menu"
            class="relative -mx-4 mt-1 flex min-h-0 w-auto min-w-0 flex-col gap-2 overflow-y-auto px-4 pb-4 group-data-[collapsible=icon]:-mx-2.5 group-data-[collapsible=icon]:px-2.5"
            data-testid="sidebar-channels-list"
        >
            <SidebarMenuItem
                v-if="!hasChannels"
                key="empty"
            >
                <div
                    v-if="canManageAccounts"
                    class="flex items-center gap-2 px-2 pt-1 pb-2"
                >
                    <Tooltip
                        v-for="platform in suggestedPlatforms"
                        :key="platform"
                    >
                        <TooltipTrigger as-child>
                            <button
                                type="button"
                                class="flex size-8 items-center justify-center rounded-[10px] border border-border-strong text-foreground transition-control group-data-[collapsible=icon]:hidden hover:bg-sidebar-action-hover focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                :aria-label="connectLabel($t, platform)"
                                :data-testid="`sidebar-channels-empty-connect-${platform}`"
                                @click="startConnect(platform)"
                            >
                                <PlatformBrandIcon :platform="platform" />
                            </button>
                        </TooltipTrigger>
                        <TooltipContent side="top">
                            {{ connectLabel($t, platform) }}
                        </TooltipContent>
                    </Tooltip>
                    <Tooltip>
                        <TooltipTrigger as-child>
                            <button
                                type="button"
                                class="flex size-8 items-center justify-center rounded-[10px] border border-dashed border-border-strong text-muted-foreground transition-control hover:border-solid hover:bg-sidebar-action-hover hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring focus-visible:outline-none"
                                :aria-label="$t('channels.connect')"
                                data-testid="sidebar-channels-empty"
                                @click="openConnectDialog()"
                            >
                                <IconPlus class="size-4" />
                            </button>
                        </TooltipTrigger>
                        <TooltipContent side="top">
                            {{ $t('channels.connect') }}
                        </TooltipContent>
                    </Tooltip>
                </div>
                <p
                    v-else
                    class="px-2 py-1.5 text-xs text-muted-foreground"
                    data-testid="sidebar-channels-empty"
                >
                    {{ $t('channels.empty') }}
                </p>
            </SidebarMenuItem>

            <template
                v-for="{ key, channel } in listEntries"
                :key="key"
            >
                <li
                    v-if="channel === null"
                    aria-hidden="true"
                    class="shrink-0 cursor-grabbing rounded-lg"
                    :class="{
                        'border border-dashed border-sidebar-border bg-sidebar-accent/60':
                            !draggedChannel,
                    }"
                    :style="placeholderStyle"
                    data-testid="sidebar-channel-placeholder"
                >
                    <div
                        v-if="draggedChannel"
                        class="flex h-9 items-center gap-2 rounded-lg bg-background ps-2 pe-2 shadow-md ring-1 ring-sidebar-border group-data-[collapsible=icon]:justify-center group-data-[collapsible=icon]:p-0.5"
                        data-testid="sidebar-channel-placeholder-preview"
                    >
                        <ChannelAvatar
                            :platform="draggedChannel.platform"
                            :src="draggedChannel.avatar_url"
                            :verified="draggedChannel.verified_badge"
                            :name="channelName(draggedChannel)"
                            :size="28"
                            ring="sidebar"
                            :reserve-space="!isCollapsedRail"
                        />
                        <span
                            class="truncate text-sm group-data-[collapsible=icon]:hidden"
                            >{{ channelName(draggedChannel) }}</span
                        >
                    </div>
                </li>
                <NavChannelItem
                    v-else
                    v-sortable-channel="sortableId(channel)"
                    :channel="channel"
                    :reorderable="reorderable"
                    :class="{ hidden: isDragged(channel) }"
                    :data-testid="`sidebar-channel-row-${channel.id}`"
                    @handle-keydown="onHandleKeydown($event, channel.id)"
                    @reconnect="reconnect(channel)"
                />
            </template>
        </TransitionGroup>
    </SidebarGroup>
</template>
