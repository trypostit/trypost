<script setup lang="ts">
import { Head, InfiniteScroll, router, usePage } from '@inertiajs/vue3';
import { IconPlus } from '@tabler/icons-vue';
import { computed, ref, watch } from 'vue';

import ChannelListItem from '@/components/app/channels/ChannelListItem.vue';
import ChannelsEmptyIllustration from '@/components/app/channels/ChannelsEmptyIllustration.vue';
import ChannelsSettingsTabs from '@/components/app/channels/ChannelsSettingsTabs.vue';
import DisconnectChannelDialog from '@/components/app/channels/DisconnectChannelDialog.vue';
import EmptyState from '@/components/app/EmptyState.vue';
import NetworkFilter from '@/components/NetworkFilter.vue';
import SettingsSearch from '@/components/settings/SettingsSearch.vue';
import { Button } from '@/components/ui/button';
import { TableLoadMore } from '@/components/ui/table';
import { orderChannels } from '@/composables/app/useChannelOrder';
import { useConnectChannelDialog } from '@/composables/app/useConnectChannelDialog';
import { useNetworkConnect } from '@/composables/app/useNetworkConnect';
import debounce from '@/debounce';
import SettingsLayout from '@/layouts/SettingsLayout.vue';
import { blank } from '@/lib/helpers';
import { channels as channelsSettings } from '@/routes/app/workspace';
import { Platform } from '@/types/app/platform';
import type {
    AvailablePlatform,
    ChannelListRow,
    ConnectedAccount,
} from '@/types/app/social-account';

interface ScrollChannelRows {
    data: ChannelListRow[];
}

const props = defineProps<{
    connectedChannels: ScrollChannelRows;
    /** Every channel of the workspace, whatever the search and filter. */
    total: number;
    /** Every network the workspace has a channel on, in channel order. */
    networks: string[];
    filters: { search: string; networks: string[] };
}>();

const channels = computed<ChannelListRow[]>(() =>
    orderChannels(props.connectedChannels.data),
);

const search = ref(props.filters.search);
const selectedNetworks = ref<string[]>(props.filters.networks);

/** Whether the workspace has any channel, whatever the search and filter. */
const hasChannels = computed((): boolean => {
    if (props.total > 0) {
        return true;
    }

    return false;
});

/** The network filter shows once there is more than one network to pick from. */
const showsNetworkFilter = computed((): boolean => {
    if (props.networks.length > 1) {
        return true;
    }

    return false;
});

const searchQuery = (): string | undefined => {
    if (blank(search.value)) {
        return undefined;
    }

    return search.value;
};

const networksQuery = (): string[] | undefined => {
    if (blank(selectedNetworks.value)) {
        return undefined;
    }

    return selectedNetworks.value;
};

/** A new search or filter reloads the list from its first page. */
const applyFilters = debounce((): void => {
    router.get(
        channelsSettings.url(),
        {
            search: searchQuery(),
            networks: networksQuery(),
        },
        {
            preserveState: true,
            preserveScroll: true,
            replace: true,
            reset: ['connectedChannels'],
        },
    );
}, 300);

watch([search, selectedNetworks], applyFilters);

const page = usePage();
const platforms = computed<AvailablePlatform[]>(
    () => (page.props.connectablePlatforms as AvailablePlatform[]) ?? [],
);
const { open: openConnectDialog, openAt } = useConnectChannelDialog();
const { startConnect, instagramMethods } = useNetworkConnect(platforms);

const canLinkFacebook = (channel: ConnectedAccount): boolean =>
    channel.platform === Platform.Instagram &&
    instagramMethods.value.includes(Platform.InstagramFacebook);

const linkFacebook = (channel: ConnectedAccount): void =>
    openAt(Platform.InstagramFacebook, channel.id);

const disconnectDialog = ref<InstanceType<
    typeof DisconnectChannelDialog
> | null>(null);

const reconnectChannel = (channel: ConnectedAccount): void =>
    startConnect(channel.platform, channel.id);

const disconnectChannel = (channel: ConnectedAccount): void =>
    disconnectDialog.value?.open(channel);
</script>

<template>
    <Head :title="$t('channels.title')" />

    <SettingsLayout
        :title="$t('channels.title')"
        :description="$t('channels.description')"
        :centered="!hasChannels"
        :total="total"
        wide
    >
        <template #actions>
            <Button data-testid="channels-connect" @click="openConnectDialog()">
                <IconPlus class="size-4" />
                {{ $t('channels.connect') }}
            </Button>
        </template>

            <div v-if="hasChannels" class="flex flex-col gap-3">
                <ChannelsSettingsTabs current="channels" class="mb-1" />

                <div class="flex items-center gap-2" data-testid="channels-toolbar">
                    <SettingsSearch
                        v-model="search"
                        class="min-w-0 flex-1"
                        :placeholder="$t('channels.list.search')"
                    />
                    <NetworkFilter
                        v-if="showsNetworkFilter"
                        v-model="selectedNetworks"
                        :networks="networks"
                        test-id="channels-network"
                        sheet-below-sm
                    />
                </div>

                <EmptyState
                    v-if="blank(channels)"
                    :title="$t('channels.list.no_results')"
                    data-testid="channels-no-results"
                >
                    <template #illustration>
                        <ChannelsEmptyIllustration />
                    </template>
                </EmptyState>

                <div
                    v-else
                    class="overflow-hidden rounded-xl border border-border bg-card"
                    data-testid="channels-list"
                >
                    <div
                        class="hidden gap-x-3 border-b border-border bg-secondary/50 px-4 py-2 text-xs font-medium text-muted-foreground md:grid md:channel-list-columns"
                        aria-hidden="true"
                    >
                        <span>{{ $t('channels.list.columns.channel') }}</span>
                        <span>{{ $t('channels.list.columns.timezone') }}</span>
                        <span>{{ $t('channels.list.columns.posting_times') }}</span>
                        <span>{{ $t('channels.list.columns.this_week') }}</span>
                        <span />
                    </div>
                    <InfiniteScroll
                        data="connectedChannels"
                        items-element="#channels-body"
                        preserve-url
                    >
                    <ul id="channels-body" class="divide-y divide-border">
                        <li
                            v-for="channel in channels"
                            :key="channel.id"
                            :data-testid="`channel-list-row-${channel.id}`"
                        >
                            <ChannelListItem
                                :channel="channel"
                                :can-link-facebook="canLinkFacebook(channel)"
                                @reconnect="reconnectChannel"
                                @link-facebook="linkFacebook"
                                @disconnect="disconnectChannel"
                            />
                        </li>
                    </ul>

                        <template #next="{ loading }">
                            <TableLoadMore v-if="loading" />
                        </template>
                    </InfiniteScroll>
                </div>
            </div>

            <EmptyState
                v-else
                :title="$t('channels.empty')"
                :description="$t('channels.empty_description')"
                data-testid="channels-empty"
            >
                <template #illustration>
                    <ChannelsEmptyIllustration />
                </template>
                <template #action>
                    <Button
                        data-testid="channels-empty-connect"
                        @click="openConnectDialog()"
                    >
                        <IconPlus class="size-4" />
                        {{ $t('channels.connect') }}
                    </Button>
                </template>
            </EmptyState>

        <DisconnectChannelDialog
            ref="disconnectDialog"
            :keyword="$t('channels.disconnect_modal.keyword')"
            @refresh="reconnectChannel"
        />
    </SettingsLayout>
</template>
