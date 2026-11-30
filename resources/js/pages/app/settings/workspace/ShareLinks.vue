<script setup lang="ts">
import { Head, InfiniteScroll } from '@inertiajs/vue3';
import { IconCheck, IconCopy, IconLink, IconPlus } from '@tabler/icons-vue';
import { trans } from 'laravel-vue-i18n';
import { computed, ref } from 'vue';

import ChannelsSettingsTabs from '@/components/app/channels/ChannelsSettingsTabs.vue';
import ConfirmDeleteModal from '@/components/app/ConfirmDeleteModal.vue';
import EmptyState from '@/components/app/EmptyState.vue';
import PlatformLogo from '@/components/PlatformLogo.vue';
import { Avatar } from '@/components/ui/avatar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { TableLoadMore } from '@/components/ui/table';
import { useConnectChannelDialog } from '@/composables/app/useConnectChannelDialog';
import date from '@/date';
import SettingsLayout from '@/layouts/SettingsLayout.vue';
import { blank, filled } from '@/lib/helpers';
import { copyToClipboard } from '@/lib/utils';
import { destroy as destroyShareLink } from '@/routes/app/share-links';
import type {
    ConnectedShareChannel,
    ShareLink,
    ShareLinkStatus,
} from '@/types/app/share-link';

const props = defineProps<{
    hasData: boolean;
    shareLinks: { data: ShareLink[] };
}>();

const COPIED_RESET_DELAY_MS = 2000;

const STATUS_VARIANTS: Record<ShareLinkStatus, 'success' | 'secondary'> = {
    active: 'success',
    expired: 'secondary',
    revoked: 'secondary',
};

const { openAt } = useConnectChannelDialog();
const removal = ref<InstanceType<typeof ConfirmDeleteModal> | null>(null);
const copiedId = ref<string | null>(null);

let copiedTimer: ReturnType<typeof setTimeout> | null = null;

const links = computed(() => props.shareLinks.data);

const openNewLink = (): void => {
    openAt('share');
};

const linkName = (link: ShareLink): string => {
    if (filled(link.label)) {
        return link.label;
    }

    return trans('share_links.manage.untitled');
};

const expiryLine = (link: ShareLink): string => {
    const when = date.formatDateTime(link.expires_at);

    if (link.status === 'active') {
        return trans('share_links.manage.expires', { date: when });
    }

    return trans('share_links.manage.expired', { date: when });
};

const creatorLine = (link: ShareLink): string => {
    const creator = link.creator;

    if (filled(creator)) {
        return trans('share_links.manage.created_by', { name: creator });
    }

    return '';
};

const channelName = (channel: ConnectedShareChannel): string => {
    if (filled(channel.name)) {
        return channel.name;
    }

    if (filled(channel.username)) {
        return channel.username;
    }

    return '';
};

const isActive = (link: ShareLink): boolean => link.status === 'active';

const hasNoChannels = (link: ShareLink): boolean => blank(link.channels);

const isCopied = (link: ShareLink): boolean => copiedId.value === link.id;

const copyLink = async (link: ShareLink): Promise<void> => {
    const url = link.url;

    if (!filled(url)) {
        return;
    }

    const didCopy = await copyToClipboard(url, undefined, {
        showSuccessToast: false,
    });

    if (!didCopy) {
        return;
    }

    copiedId.value = link.id;

    if (copiedTimer !== null) {
        clearTimeout(copiedTimer);
    }

    copiedTimer = setTimeout(() => {
        copiedId.value = null;
    }, COPIED_RESET_DELAY_MS);
};

const confirmRemoval = (link: ShareLink): void => {
    removal.value?.open({
        url: destroyShareLink.url(link.id),
        visit: { reset: ['shareLinks'] },
    });
};
</script>

<template>
    <Head :title="$t('share_links.manage.title')" />

    <SettingsLayout
        :title="$t('share_links.manage.title')"
        :description="$t('share_links.manage.description')"
        :centered="!hasData"
        wide
    >
        <template #actions>
            <Button data-testid="share-links-new" @click="openNewLink">
                <IconPlus class="size-4" />
                {{ $t('share_links.manage.new') }}
            </Button>
        </template>

        <div class="flex flex-col gap-4">
            <ChannelsSettingsTabs v-if="hasData" current="links" />

            <div
                v-if="hasData"
                class="overflow-hidden rounded-xl border border-border bg-card"
                data-testid="share-links-list"
            >
                <InfiniteScroll
                    data="shareLinks"
                    items-element="#share-links-body"
                    preserve-url
                >
                    <ul id="share-links-body" class="divide-y divide-border">
                        <li
                            v-for="link in links"
                            :key="link.id"
                            class="flex flex-col gap-3 px-4 py-4 sm:flex-row sm:items-center"
                            :data-testid="`share-link-row-${link.id}`"
                        >
                            <div class="flex min-w-0 flex-1 flex-col gap-1">
                                <div class="flex min-w-0 items-center gap-2">
                                    <span
                                        class="truncate text-sm font-medium text-foreground"
                                    >
                                        {{ linkName(link) }}
                                    </span>
                                    <Badge
                                        :variant="STATUS_VARIANTS[link.status]"
                                        :data-testid="`share-link-status-${link.id}`"
                                    >
                                        {{
                                            $t(
                                                `share_links.manage.status.${link.status}`,
                                            )
                                        }}
                                    </Badge>
                                </div>
                                <p class="text-xs text-muted-foreground">
                                    {{ expiryLine(link) }}
                                    <template v-if="link.creator">
                                        · {{ creatorLine(link) }}
                                    </template>
                                </p>
                            </div>

                            <div
                                class="flex items-center gap-1"
                                :data-testid="`share-link-channels-${link.id}`"
                            >
                                <span
                                    v-if="hasNoChannels(link)"
                                    class="text-xs text-muted-foreground"
                                >
                                    {{ $t('share_links.manage.no_channels') }}
                                </span>
                                <div
                                    v-for="channel in link.channels"
                                    :key="channel.id"
                                    class="relative"
                                    :title="channelName(channel)"
                                >
                                    <Avatar
                                        :src="channel.avatar"
                                        :name="channelName(channel)"
                                        class="size-7"
                                    />
                                    <PlatformLogo
                                        :platform="channel.platform"
                                        :size="12"
                                        class="absolute -end-1 -bottom-1"
                                    />
                                </div>
                            </div>

                            <div
                                v-if="isActive(link)"
                                class="flex items-center gap-2"
                            >
                                <Button
                                    variant="outline"
                                    size="sm"
                                    :data-testid="`share-link-copy-${link.id}`"
                                    @click="copyLink(link)"
                                >
                                    <IconCheck
                                        v-if="isCopied(link)"
                                        class="size-4"
                                    />
                                    <IconCopy v-else class="size-4" />
                                    {{ $t('share_links.manage.copy') }}
                                </Button>
                                <Button
                                    variant="ghost"
                                    size="sm"
                                    :data-testid="`share-link-remove-${link.id}`"
                                    @click="confirmRemoval(link)"
                                >
                                    {{ $t('share_links.manage.remove') }}
                                </Button>
                            </div>
                        </li>
                    </ul>

                    <template #next="{ loading }">
                        <TableLoadMore v-if="loading" />
                    </template>
                </InfiniteScroll>
            </div>

            <EmptyState
                v-else
                :icon="IconLink"
                :title="$t('share_links.manage.empty_title')"
                :description="$t('share_links.manage.empty_description')"
                data-testid="share-links-empty"
            >
                <template #action>
                    <Button
                        data-testid="share-links-empty-new"
                        @click="openNewLink"
                    >
                        <IconPlus class="size-4" />
                        {{ $t('share_links.manage.new') }}
                    </Button>
                </template>
            </EmptyState>
        </div>

        <ConfirmDeleteModal
            ref="removal"
            method="delete"
            :title="$t('share_links.manage.remove_title')"
            :description="$t('share_links.manage.remove_description')"
            :action="$t('share_links.manage.remove')"
            :cancel="$t('common.cancel')"
            action-test-id="share-link-remove-confirm"
        />
    </SettingsLayout>
</template>
