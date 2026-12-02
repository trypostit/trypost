<script setup lang="ts">
import { IconBuilding, IconExternalLink } from '@tabler/icons-vue';
import { computed } from 'vue';

import EmptyMessage from '@/components/admin/shared/EmptyMessage.vue';
import NetworkChips from '@/components/admin/users/profile/NetworkChips.vue';
import PlatformLogo from '@/components/PlatformLogo.vue';
import SettingsSection from '@/components/settings/SettingsSection.vue';
import SortableTable from '@/components/SortableTable.vue';
import { Avatar } from '@/components/ui/avatar';
import { Badge, type BadgeVariant } from '@/components/ui/badge';
import date from '@/date';
import dayjs from '@/dayjs';
import { channelDisplayName, channelStatus } from '@/lib/admin/channels';
import { countLabel } from '@/lib/admin/format';
import { featureLabel } from '@/lib/admin/permissions';
import { blank, filled, transform } from '@/lib/helpers';
import { formatFullNumber } from '@/lib/utils';
import type { AdminUserChannel, AdminUserWorkspaceDetail, AdminUserWorkspacesData } from '@/types/admin/users';
import type { TableColumn } from '@/types/table';

type ChannelColumn = 'name' | 'followers' | 'status' | 'checked';

interface ChannelRow {
    id: string;
    platform: string;
    name: string;
    profileUrl: string | null;
    followers: number | null;
    status: string;
    statusVariant: BadgeVariant;
    missingPermissions: string | null;
    checked: number | null;
    lastChecked: string;
}

const CHANNEL_COLUMNS: TableColumn<ChannelColumn>[] = [
    { key: 'name', label: 'Channel' },
    { key: 'followers', label: 'Followers', numeric: true },
    { key: 'status', label: 'Status' },
    { key: 'checked', label: 'Last checked', numeric: true },
];

const props = defineProps<{
    data: AdminUserWorkspacesData;
}>();

const channelsTotal = computed((): string => `${countLabel(props.data.channels_total, 'channel', 'channels')} across all workspaces`);

const role = (workspace: AdminUserWorkspaceDetail): string => {
    if (workspace.is_owner) {
        return 'Owner';
    }

    if (workspace.is_admin) {
        return 'Admin';
    }

    if (workspace.requires_approval) {
        return 'Member, needs approval';
    }

    return 'Member';
};

const lastChecked = (channel: AdminUserChannel): string => {
    if (filled(channel.last_verified_at)) {
        return `Checked ${date.diffForHumans(channel.last_verified_at)}`;
    }

    return 'Never checked';
};

const missingPermissionsLabel = (channel: AdminUserChannel): string | null => {
    if (filled(channel.missing_permissions)) {
        return `Missing: ${channel.missing_permissions.map(featureLabel).join(', ')}`;
    }

    return null;
};

const workspaceDescription = (workspace: AdminUserWorkspaceDetail): string =>
    `${role(workspace)} · created ${date.formatDate(workspace.created_at)}`;

const channelRow = (channel: AdminUserChannel): ChannelRow => {
    const status = channelStatus(channel.status);

    return {
        id: channel.id,
        platform: channel.platform,
        name: channelDisplayName(channel.name, channel.platform),
        profileUrl: channel.profile_url,
        followers: channel.followers,
        status: status.label,
        statusVariant: status.variant,
        missingPermissions: missingPermissionsLabel(channel),
        checked: transform(channel.last_verified_at, (verifiedAt) => dayjs(verifiedAt).valueOf(), null),
        lastChecked: lastChecked(channel),
    };
};

const channelKey = (row: ChannelRow): string => row.id;

const followersText = (row: ChannelRow): string => {
    if (filled(row.followers)) {
        return formatFullNumber(row.followers);
    }

    return '—';
};

const workspaceRows = computed(() =>
    props.data.workspaces.map((workspace) => ({
        ...workspace,
        title: `${workspace.name} (${formatFullNumber(workspace.channels.length)})`,
        description: workspaceDescription(workspace),
        channels: workspace.channels.map(channelRow),
    })),
);
</script>

<template>
    <div class="flex flex-col gap-10" data-testid="admin-user-workspaces">
        <div
            class="rounded-xl border border-border bg-muted/50 p-5 sm:p-6"
            data-testid="admin-user-channels-overview"
        >
            <SettingsSection title="Connected channels" :description="channelsTotal">
                <EmptyMessage v-if="blank(data.channels_by_network)">No channels connected.</EmptyMessage>
                <NetworkChips v-else :counts="data.channels_by_network" test-id="admin-user-channels-by-network" />
            </SettingsSection>
        </div>

        <EmptyMessage v-if="blank(data.workspaces)">This user is not in any workspace.</EmptyMessage>

        <SettingsSection
            v-for="workspace in workspaceRows"
            :key="workspace.id"
            :title="workspace.title"
            :description="workspace.description"
        >
            <NetworkChips
                v-if="filled(workspace.channels_by_network)"
                :counts="workspace.channels_by_network"
                :test-id="`admin-user-workspace-networks-${workspace.id}`"
            />
            <div
                class="overflow-hidden rounded-xl border border-border bg-card"
                :data-testid="`admin-user-workspace-${workspace.id}`"
            >
                <EmptyMessage v-if="blank(workspace.channels)" variant="inset">
                    No channels connected.
                </EmptyMessage>
                <SortableTable
                    v-else
                    :columns="CHANNEL_COLUMNS"
                    :rows="workspace.channels"
                    :row-key="channelKey"
                    default-sort="followers"
                    class="[&>div:first-child]:border-t-0"
                    :test-id="`admin-user-workspace-channels-${workspace.id}`"
                >
                    <template #cell-name="{ row }">
                        <span class="flex min-w-0 items-center gap-2.5">
                            <PlatformLogo :platform="row.platform" size="xs" />
                            <a
                                v-if="filled(row.profileUrl)"
                                :href="row.profileUrl"
                                target="_blank"
                                rel="noopener noreferrer"
                                class="inline-flex min-w-0 items-center gap-1 text-sm font-medium text-foreground hover:underline focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring"
                                :data-testid="`admin-user-channel-profile-${row.id}`"
                            >
                                <span class="truncate">{{ row.name }}</span>
                                <IconExternalLink class="size-3.5 shrink-0 text-muted-foreground" />
                            </a>
                            <span v-else class="truncate text-sm font-medium text-foreground">{{ row.name }}</span>
                        </span>
                    </template>
                    <template #cell-followers="{ row }">
                        <span class="text-sm font-medium text-foreground">{{ followersText(row) }}</span>
                    </template>
                    <template #cell-status="{ row }">
                        <span class="flex items-center gap-2">
                            <Badge :variant="row.statusVariant">{{ row.status }}</Badge>
                            <Badge
                                v-if="filled(row.missingPermissions)"
                                variant="warning"
                                :data-testid="`admin-user-channel-permissions-${row.id}`"
                                >{{ row.missingPermissions }}</Badge
                            >
                        </span>
                    </template>
                    <template #cell-checked="{ row }">
                        <span class="text-sm text-muted-foreground">{{ row.lastChecked }}</span>
                    </template>
                </SortableTable>
                <p
                    class="border-y border-border bg-muted/60 px-5 py-2.5 text-xs font-medium text-muted-foreground sm:px-6"
                >
                    Members
                </p>
                <ul class="divide-y divide-border">
                    <li
                        v-for="member in workspace.members"
                        :key="member.id"
                        class="flex items-center gap-3 px-5 py-3 sm:px-6"
                    >
                        <Avatar
                            :src="null"
                            :name="member.name"
                            class="size-7 shrink-0 rounded-lg"
                            fallback-class="bg-primary-subtle text-primary-text text-xs font-medium"
                        />
                        <div class="grid min-w-0 flex-1">
                            <span class="truncate text-sm text-foreground">{{ member.name }}</span>
                            <span class="truncate text-xs text-muted-foreground">{{
                                member.email
                            }}</span>
                        </div>
                        <Badge v-if="member.is_owner" variant="secondary">Owner</Badge>
                    </li>
                </ul>
            </div>
        </SettingsSection>

        <SettingsSection
            v-if="filled(data.pending_invites)"
            title="Pending invitations"
            description="Sent from the account they own, not accepted yet."
        >
            <ul class="flex flex-col gap-2">
                <li
                    v-for="invite in data.pending_invites"
                    :key="invite.id"
                    class="flex items-center gap-3 rounded-xl border border-border bg-card p-4"
                >
                    <IconBuilding class="size-4 shrink-0 text-muted-foreground" />
                    <span class="min-w-0 flex-1 truncate text-sm text-foreground">{{
                        invite.email
                    }}</span>
                    <Badge v-if="invite.is_admin" variant="secondary">Admin</Badge>
                </li>
            </ul>
        </SettingsSection>
    </div>
</template>
