<script setup lang="ts">
import { IconKey, IconWebhook } from '@tabler/icons-vue';
import McpModelContextProtocol from '@thesvg/vue/mcp-model-context-protocol';
import { computed, type Component } from 'vue';

import AdminEmptyState from '@/components/admin/shared/AdminEmptyState.vue';
import SettingsListRow from '@/components/settings/SettingsListRow.vue';
import SettingsSection from '@/components/settings/SettingsSection.vue';
import { Badge } from '@/components/ui/badge';
import date from '@/date';
import { countLabel, joinFilled } from '@/lib/admin/format';
import { blank, filled } from '@/lib/helpers';
import { mcpAppLogoFor } from '@/lib/mcpClients';
import { mediaSourceLogos } from '@/lib/mediaSourceLogos';
import type { BadgeVariant } from '@/types/admin/shared';
import type { AdminUserIntegrationsData } from '@/types/admin/users';
import type { WebhookStatusValue } from '@/types/webhook-status';

const WEBHOOK_STATUS_BADGES: Record<WebhookStatusValue, { label: string; variant: BadgeVariant }> = {
    enabled: { label: 'Enabled', variant: 'success' },
    paused: { label: 'Paused', variant: 'warning' },
    disabled: { label: 'Disabled', variant: 'destructive' },
};

const props = defineProps<{
    data: AdminUserIntegrationsData;
}>();

const lastUsed = (value: string | null): string => {
    if (filled(value)) {
        return `Last used ${date.diffForHumans(value)}`;
    }

    return 'Never used';
};

const created = (value: string | null): string | null => {
    if (filled(value)) {
        return `Created ${date.formatDate(value)}`;
    }

    return null;
};

const orUnnamed = (value: string | null): string => {
    if (filled(value)) {
        return value;
    }

    return 'Unnamed';
};

const mcpLogo = (client: string | null): { logo: Component; logoClass?: string } => {
    const brand = mcpAppLogoFor(client);

    if (filled(brand)) {
        return { logo: brand.logo, logoClass: brand.logoClass };
    }

    return { logo: McpModelContextProtocol };
};

const failuresLabel = (failures: number): string => {
    if (failures === 0) {
        return 'No failures';
    }

    return countLabel(failures, 'failure in a row', 'failures in a row');
};

const apiKeys = computed(() =>
    props.data.api_keys.map((key) => ({
        id: key.id,
        name: orUnnamed(key.name),
        detail: joinFilled([key.workspace_name, created(key.created_at), lastUsed(key.last_used_at)]),
        revoked: key.revoked,
    })),
);

const mcpApps = computed(() =>
    props.data.mcp_apps.map((app) => {
        const { logo, logoClass } = mcpLogo(app.client);

        return {
            id: app.id,
            name: orUnnamed(app.client),
            logo,
            logoClass: ['size-5 text-foreground', logoClass],
            detail: joinFilled([app.workspace_name, created(app.created_at), lastUsed(app.last_used_at)]),
        };
    }),
);

const webhooks = computed(() =>
    props.data.webhooks.map((webhook) => ({
        id: webhook.id,
        host: webhook.host,
        detail: joinFilled([
            webhook.workspace_name,
            countLabel(webhook.events.length, 'event', 'events'),
            failuresLabel(webhook.consecutive_failures),
        ]),
        badge: WEBHOOK_STATUS_BADGES[webhook.status],
    })),
);

const mediaSources = computed(() =>
    props.data.media_sources.map((source) => ({
        id: source.id,
        testId: `admin-user-media-source-${source.source}`,
        label: source.label,
        ...mediaSourceLogos[source.source],
        connected: created(source.connected_at),
    })),
);
</script>

<template>
    <div class="flex flex-col gap-10" data-testid="admin-user-integrations">
        <SettingsSection title="API keys">
            <AdminEmptyState v-if="blank(data.api_keys)">No API keys.</AdminEmptyState>
            <ul v-else class="flex flex-col gap-2">
                <SettingsListRow v-for="key in apiKeys" :key="key.id" :icon="IconKey">
                    <p class="truncate text-sm font-emphasis text-foreground">
                        {{ key.name }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ key.detail }}
                    </p>
                    <template #actions>
                        <Badge v-if="key.revoked" variant="secondary">Revoked</Badge>
                        <Badge v-else variant="success">Active</Badge>
                    </template>
                </SettingsListRow>
            </ul>
        </SettingsSection>

        <SettingsSection
            title="AI apps (MCP)"
            description="The AI apps connected to TryPost with this user's account."
        >
            <AdminEmptyState v-if="blank(data.mcp_apps)">No AI app connected.</AdminEmptyState>
            <ul v-else class="flex flex-col gap-2">
                <SettingsListRow
                    v-for="app in mcpApps"
                    :key="app.id"
                    :data-testid="`admin-user-mcp-${app.id}`"
                >
                    <template #media>
                        <span
                            class="inline-flex size-10 shrink-0 items-center justify-center rounded-lg bg-muted"
                        >
                            <component :is="app.logo" aria-hidden="true" :class="app.logoClass" />
                        </span>
                    </template>
                    <p class="truncate text-sm font-emphasis text-foreground">
                        {{ app.name }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ app.detail }}
                    </p>
                </SettingsListRow>
            </ul>
        </SettingsSection>

        <SettingsSection
            title="Webhooks"
            description="In the workspaces this user is in."
        >
            <AdminEmptyState v-if="blank(data.webhooks)">No webhooks.</AdminEmptyState>
            <ul v-else class="flex flex-col gap-2">
                <SettingsListRow v-for="webhook in webhooks" :key="webhook.id" :icon="IconWebhook">
                    <p class="truncate text-sm font-emphasis text-foreground">
                        {{ webhook.host }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ webhook.detail }}
                    </p>
                    <template #actions>
                        <Badge :variant="webhook.badge.variant">{{ webhook.badge.label }}</Badge>
                    </template>
                </SettingsListRow>
            </ul>
        </SettingsSection>

        <SettingsSection title="Media sources">
            <AdminEmptyState v-if="blank(data.media_sources)">No media source connected.</AdminEmptyState>
            <ul v-else class="flex flex-col gap-2">
                <SettingsListRow v-for="source in mediaSources" :key="source.id" :data-testid="source.testId">
                    <template #media>
                        <span
                            class="inline-flex size-10 shrink-0 items-center justify-center rounded-lg bg-muted"
                        >
                            <component
                                :is="source.logo"
                                aria-hidden="true"
                                :class="['size-5 text-foreground', source.logoClass]"
                            />
                        </span>
                    </template>
                    <p class="truncate text-sm font-emphasis text-foreground">
                        {{ source.label }}
                    </p>
                    <p class="text-xs text-muted-foreground">
                        {{ source.connected }}
                    </p>
                </SettingsListRow>
            </ul>
        </SettingsSection>
    </div>
</template>
