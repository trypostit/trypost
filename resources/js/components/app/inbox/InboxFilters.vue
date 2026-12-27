<script setup lang="ts">
import {
    IconCheck,
    IconChevronDown,
    IconFilter2,
    IconMessages,
} from '@tabler/icons-vue';
import { wTrans } from 'laravel-vue-i18n';
import { computed, ref, watch } from 'vue';

import InboxTooltip from '@/components/app/inbox/InboxTooltip.vue';
import PostChannelFilter from '@/components/app/posts/PostChannelFilter.vue';
import ResponsivePopover from '@/components/app/ResponsivePopover.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuLabel,
    DropdownMenuSeparator,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import { getPlatformLabel } from '@/composables/usePlatformLogo';
import { DEFAULT_INBOX_FILTERS } from '@/lib/app/inbox/filters';
import { blank, filled } from '@/lib/helpers';
import { formatNumberCompact } from '@/lib/utils';
import type {
    InboxChannel,
    InboxDateRange,
    InboxFilterChannel,
    InboxFilters,
    InboxSort,
    InboxStatusFilter,
    InboxTab,
    InboxTabCounts,
} from '@/types/app/inbox';

const props = defineProps<{
    filters: InboxFilters;
    channels: InboxChannel[];
    filterChannels: InboxFilterChannel[];
    counts: InboxTabCounts;
    showsTabsOnly?: boolean;
}>();

const emit = defineEmits<{
    change: [filters: InboxFilters];
}>();

const STATUSES: InboxStatusFilter[] = [
    'all',
    'unanswered',
    'answered',
    'resolved',
];
const SORTS: InboxSort[] = ['unanswered_first', 'newest', 'oldest'];
const RANGES: InboxDateRange[] = ['7d', '30d', '6m', '12m'];

interface TabItem {
    tab: InboxTab;
    count: number;
}

const tabs = computed((): TabItem[] => {
    const items: TabItem[] = [
        { tab: 'comments', count: props.counts.comments },
    ];

    if (filled(props.counts.mentions)) {
        items.push({ tab: 'mentions', count: props.counts.mentions });
    }

    if (filled(props.counts.messages)) {
        items.push({ tab: 'messages', count: props.counts.messages });
    }

    return items;
});

const STATUS_LABEL_KEYS: Record<InboxTab, string> = {
    comments: 'inbox.filters.status_label',
    mentions: 'inbox.filters.status_label_mentions',
    messages: 'inbox.filters.status_label_messages',
};

const TAB_COUNT_KEYS: Record<InboxTab, string> = {
    comments: 'inbox.posts.open',
    mentions: 'inbox.mentions.open_count',
    messages: 'inbox.direct.open_count',
};

const activeTab = computed(
    () =>
        tabs.value.find((item) => item.tab === props.filters.tab) ??
        tabs.value[0],
);

interface UnavailableReason {
    key: string;
    params?: Record<string, string>;
}

/**
 * On Mentions and Messages, a channel whose network has no such tab, or that
 * must be reconnected for it, cannot be picked. The reason stays a lang key so
 * the template resolves it.
 */
const reasonFor = (
    tab: InboxTab,
    channel: InboxChannel,
): UnavailableReason | null => {
    const network = { network: getPlatformLabel(channel.platform) };

    if (tab === 'mentions') {
        if (!channel.supports_mentions) {
            return {
                key: 'inbox.mentions.unsupported_channel',
                params: network,
            };
        }

        if (channel.has_mention_access) {
            return null;
        }

        return { key: 'inbox.mentions.reconnect_channel' };
    }

    if (tab === 'messages') {
        if (!channel.supports_direct_messages) {
            return { key: 'inbox.direct.unsupported_channel', params: network };
        }

        if (channel.has_direct_message_access) {
            return null;
        }

        return { key: 'inbox.direct.reconnect_channel' };
    }

    return null;
};

const NO_INBOX_REASON: UnavailableReason = {
    key: 'inbox.filters.unavailable.network',
};

/** Why a channel cannot be picked here: its network has no inbox, or the current tab does not cover it. */
const unavailableReasonFor = (
    channel: InboxFilterChannel,
): UnavailableReason | null => {
    const inboxChannel = props.channels.find((item) => item.id === channel.id);

    if (!channel.has_inbox || !inboxChannel) {
        return NO_INBOX_REASON;
    }

    return reasonFor(props.filters.tab, inboxChannel);
};

const disabledReasonFor = (channel: InboxFilterChannel): string | null => {
    const reason = unavailableReasonFor(channel);

    if (!reason) {
        return null;
    }

    return wTrans(reason.key, reason.params).value;
};

const channelLabel = (channel: InboxFilterChannel): string => {
    if (filled(channel.display_name)) {
        return channel.display_name;
    }

    return channel.username;
};

const channelOptions = computed(() =>
    props.filterChannels.map((channel) => ({
        id: channel.id,
        platform: channel.platform,
        display_label: channelLabel(channel),
        username: channel.username,
        avatar_url: channel.avatar_url,
        status: channel.status,
        disabled_reason: disabledReasonFor(channel),
    })),
);

const change = (patch: Partial<InboxFilters>): void => {
    emit('change', { ...props.filters, ...patch });
};

const hasSameIds = (left: string[], right: string[]): boolean => {
    if (left.length !== right.length) {
        return false;
    }

    return left.every((id) => right.includes(id));
};

const selectedChannelIds = ref<string[]>([...props.filters.channels]);

watch(
    () => props.filters.channels,
    (channels) => {
        if (!hasSameIds(selectedChannelIds.value, channels)) {
            selectedChannelIds.value = [...channels];
        }
    },
);

watch(
    selectedChannelIds,
    (channelIds) => {
        if (!hasSameIds(channelIds, props.filters.channels)) {
            change({ channels: channelIds });
        }
    },
    { deep: true },
);

/** The picked channels that can still be used on a tab. */
const channelsUsableOn = (tab: InboxTab): string[] =>
    props.filters.channels.filter((id) => {
        const channel = props.channels.find((item) => item.id === id);

        if (!channel) {
            return false;
        }

        return blank(reasonFor(tab, channel));
    });

const selectStatus = (status: InboxStatusFilter): void => {
    change({ status });
};

const selectSort = (sort: InboxSort): void => {
    change({ sort });
};

const selectRange = (range: InboxDateRange): void => {
    change({ range });
};

const resetFilters = (): void => {
    emit('change', {
        ...DEFAULT_INBOX_FILTERS,
        tab: props.filters.tab,
        channel: props.filters.channel,
    });
};

const selectTab = (tab: InboxTab): void => {
    isTabSheetOpen.value = false;

    if (tab === props.filters.tab) {
        return;
    }

    change({ tab, channels: channelsUsableOn(tab) });
};

const isTabSheetOpen = ref<boolean>(false);

const isActiveTab = (item: TabItem): boolean =>
    item.tab === activeTab.value.tab;

const tabAriaCurrent = (item: TabItem): 'page' | undefined => {
    if (isActiveTab(item)) {
        return 'page';
    }

    return undefined;
};

const tabClass = (item: TabItem): string => {
    if (isActiveTab(item)) {
        return 'text-foreground';
    }

    return 'text-muted-foreground hover:text-foreground';
};

const tabCountTestId = (item: TabItem): string => {
    if (item.tab === 'comments') {
        return 'inbox-comments-count';
    }

    return `inbox-${item.tab}-count`;
};

const isSelectedStatus = (status: InboxStatusFilter): boolean =>
    props.filters.status === status;

const isSelectedSort = (sort: InboxSort): boolean =>
    props.filters.sort === sort;

const isSelectedRange = (range: InboxDateRange): boolean =>
    props.filters.range === range;

type Translate = (key: string, replacements?: Record<string, string>) => string;

const statusFilterLabel = (translate: Translate): string =>
    `${translate(STATUS_LABEL_KEYS[props.filters.tab])}: ${translate(`inbox.filters.status.${props.filters.status}`)}`;
</script>

<template>
    <div
        class="mx-4 mt-2 flex h-12 min-w-0 shrink-0 items-center justify-between gap-4 border-b border-border-strong md:mx-8"
        data-testid="inbox-filters"
    >
        <nav
            class="flex shrink-0 gap-4 self-end max-md:hidden"
            :aria-label="$t('inbox.title')"
        >
            <button
                v-for="item in tabs"
                :key="item.tab"
                type="button"
                :aria-current="tabAriaCurrent(item)"
                class="group relative inline-flex h-[45px] shrink-0 items-center gap-2 px-2 text-sm font-medium transition-control after:absolute after:inset-x-0.5 after:-bottom-px after:h-px after:bg-primary-text after:opacity-0 focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring aria-[current=page]:after:opacity-100"
                :class="tabClass(item)"
                :data-testid="`inbox-tab-${item.tab}`"
                @click="selectTab(item.tab)"
            >
                {{ $t(`inbox.tabs.${item.tab}`) }}
                <span
                    class="inline-flex h-4.5 min-w-4.5 items-center justify-center rounded-full bg-secondary px-1 text-xs font-medium text-foreground tabular-nums group-aria-[current=page]:bg-primary-selected group-aria-[current=page]:text-primary-text"
                    :aria-label="
                        $tChoice(TAB_COUNT_KEYS[item.tab], item.count, {
                            count: String(item.count),
                        })
                    "
                    :data-testid="tabCountTestId(item)"
                    >{{ formatNumberCompact(item.count) }}</span
                >
            </button>
        </nav>

        <ResponsivePopover
            v-model:open="isTabSheetOpen"
            :title="$t('inbox.title')"
            test-id="inbox-tab-sheet"
            align="start"
            content-class="w-56 p-1"
            sheet-class="px-4 pb-6"
        >
            <template #trigger>
                <button
                    type="button"
                    class="-ms-1 inline-flex h-8 min-w-0 items-center gap-1 rounded-lg px-1 text-base font-medium text-foreground transition-control hover:bg-accent focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring md:hidden"
                    data-testid="inbox-tab-menu"
                >
                    <span class="truncate">{{
                        $t(`inbox.tabs.${activeTab.tab}`)
                    }}</span>
                    <span
                        class="inline-flex h-4.5 min-w-4.5 shrink-0 items-center justify-center rounded-full bg-secondary px-1 text-xs font-medium text-foreground tabular-nums"
                        data-testid="inbox-tab-menu-count"
                        >{{ formatNumberCompact(activeTab.count) }}</span
                    >
                    <IconChevronDown
                        class="size-4 shrink-0 text-muted-foreground"
                    />
                </button>
            </template>
            <nav class="flex flex-col gap-1" :aria-label="$t('inbox.title')">
                <button
                    v-for="item in tabs"
                    :key="item.tab"
                    type="button"
                    :aria-current="tabAriaCurrent(item)"
                    class="flex h-9 items-center gap-2 rounded-md px-2 text-start text-sm font-medium text-foreground transition-control hover:bg-accent focus-visible:bg-accent focus-visible:outline-none max-sm:h-11 max-sm:text-base"
                    :data-testid="`inbox-tab-sheet-${item.tab}`"
                    @click="selectTab(item.tab)"
                >
                    {{ $t(`inbox.tabs.${item.tab}`) }}
                    <span
                        class="inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-secondary px-1.5 text-xs font-medium text-foreground tabular-nums"
                        >{{ formatNumberCompact(item.count) }}</span
                    >
                    <IconCheck
                        v-if="isActiveTab(item)"
                        class="ms-auto size-4 text-foreground"
                    />
                </button>
            </nav>
        </ResponsivePopover>

        <div
            v-if="!showsTabsOnly"
            class="flex min-w-0 items-center gap-1 max-md:shrink-0 md:gap-3"
        >
            <PostChannelFilter
                v-if="!filters.channel"
                v-model="selectedChannelIds"
                :channels="channelOptions"
                test-id="inbox-channel"
                bare-on-mobile
            />

            <div class="contents max-md:hidden">
                <InboxTooltip
                    :label="$t(STATUS_LABEL_KEYS[filters.tab])"
                    wraps-trigger
                >
                    <DropdownMenu>
                        <DropdownMenuTrigger as-child>
                            <Button
                                variant="ghost"
                                class="shrink-0 data-[state=open]:bg-accent"
                                :aria-label="statusFilterLabel($t)"
                                data-testid="inbox-status-filter"
                            >
                                <IconMessages
                                    class="size-4 text-muted-foreground"
                                />
                                <span class="hidden sm:inline">{{
                                    $t(`inbox.filters.status.${filters.status}`)
                                }}</span>
                                <IconChevronDown
                                    class="size-4 text-muted-foreground"
                                />
                            </Button>
                        </DropdownMenuTrigger>
                        <DropdownMenuContent align="end">
                            <DropdownMenuItem
                                v-for="status in STATUSES"
                                :key="status"
                                :data-testid="`inbox-status-${status}`"
                                @select="selectStatus(status)"
                            >
                                <IconCheck
                                    class="size-4"
                                    :class="{
                                        invisible: !isSelectedStatus(status),
                                    }"
                                />
                                {{ $t(`inbox.filters.status.${status}`) }}
                            </DropdownMenuItem>
                        </DropdownMenuContent>
                    </DropdownMenu>
                </InboxTooltip>
            </div>

            <InboxTooltip :label="$t('inbox.filters.menu')" wraps-trigger>
                <DropdownMenu>
                    <DropdownMenuTrigger as-child>
                        <Button
                            variant="ghost"
                            size="icon"
                            class="shrink-0 data-[state=open]:bg-accent"
                            :aria-label="$t('inbox.filters.menu')"
                            data-testid="inbox-filters-menu"
                        >
                            <IconFilter2 class="size-4 text-muted-foreground" />
                        </Button>
                    </DropdownMenuTrigger>
                    <DropdownMenuContent align="end" class="w-56">
                        <div class="md:hidden">
                            <DropdownMenuLabel
                                class="text-xs font-normal text-muted-foreground"
                            >
                                {{ $t(STATUS_LABEL_KEYS[filters.tab]) }}
                            </DropdownMenuLabel>
                            <DropdownMenuItem
                                v-for="status in STATUSES"
                                :key="status"
                                :data-testid="`inbox-menu-status-${status}`"
                                @select="selectStatus(status)"
                            >
                                {{ $t(`inbox.filters.status.${status}`) }}
                                <IconCheck
                                    v-if="isSelectedStatus(status)"
                                    class="ms-auto size-4"
                                />
                            </DropdownMenuItem>
                            <DropdownMenuSeparator />
                        </div>
                        <DropdownMenuLabel
                            class="text-xs font-normal text-muted-foreground"
                        >
                            {{ $t('inbox.filters.sort_by') }}
                        </DropdownMenuLabel>
                        <DropdownMenuItem
                            v-for="sort in SORTS"
                            :key="sort"
                            :data-testid="`inbox-sort-${sort}`"
                            @select="selectSort(sort)"
                        >
                            {{ $t(`inbox.filters.sort.${sort}`) }}
                            <IconCheck
                                v-if="isSelectedSort(sort)"
                                class="ms-auto size-4"
                            />
                        </DropdownMenuItem>
                        <DropdownMenuSeparator />
                        <DropdownMenuLabel
                            class="text-xs font-normal text-muted-foreground"
                        >
                            {{ $t('inbox.filters.range_label') }}
                        </DropdownMenuLabel>
                        <DropdownMenuItem
                            v-for="range in RANGES"
                            :key="range"
                            :data-testid="`inbox-range-${range}`"
                            @select="selectRange(range)"
                        >
                            {{ $t(`inbox.filters.range.${range}`) }}
                            <IconCheck
                                v-if="isSelectedRange(range)"
                                class="ms-auto size-4"
                            />
                        </DropdownMenuItem>
                        <DropdownMenuSeparator />
                        <DropdownMenuItem
                            data-testid="inbox-reset-filters"
                            @select="resetFilters"
                        >
                            {{ $t('inbox.filters.reset') }}
                        </DropdownMenuItem>
                    </DropdownMenuContent>
                </DropdownMenu>
            </InboxTooltip>

            <slot name="actions" />
            <slot name="view" />
        </div>
    </div>
</template>
