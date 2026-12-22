<script setup lang="ts">
import { Head, Link, usePoll } from '@inertiajs/vue3';
import {
    IconDotsVertical,
    IconMcp,
    IconPlus,
    IconTrash,
} from '@tabler/icons-vue';
import { computed, ref, type Component } from 'vue';

import EmptyState from '@/components/app/EmptyState.vue';
import McpEmptyIllustration from '@/components/app/mcp/McpEmptyIllustration.vue';
import ConfirmDeleteModal from '@/components/ConfirmDeleteModal.vue';
import SettingsListRow from '@/components/settings/SettingsListRow.vue';
import { Button } from '@/components/ui/button';
import {
    DropdownMenu,
    DropdownMenuContent,
    DropdownMenuItem,
    DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu';
import date from '@/date';
import SettingsLayout from '@/layouts/SettingsLayout.vue';
import { DOCS_URL } from '@/lib/app/docs';
import { filled } from '@/lib/helpers';
import { mcpAppLogoFor } from '@/lib/mcpClients';
import { show as showIntegration } from '@/routes/app/integrations';
import { disconnect as mcpDisconnect } from '@/routes/app/mcp';
import type { McpAppLogo } from '@/types/app/mcp';

interface ConnectedClient {
    client_id: string;
    name: string;
    can_disconnect: boolean;
    last_used_at: string | null;
}

const props = defineProps<{
    connectedClients: ConnectedClient[];
}>();

const hasConnectedClients = computed(() => filled(props.connectedClients));

const docsUrl = `${DOCS_URL}/ai/introduction`;

/** The app's brand mark when it is one we know. */
const connectedRows = computed(() =>
    props.connectedClients.map((client) => ({ ...client, brand: mcpAppLogoFor(client.name) })),
);
const deleteModal = ref<InstanceType<typeof ConfirmDeleteModal> | null>(null);

usePoll(1000, {
    only: ['connectedClients'],
});

const rowIcon = (brand: McpAppLogo | null): Component | undefined => {
    if (filled(brand)) {
        return undefined;
    }

    return IconMcp;
};

const lastUsed = (client: ConnectedClient, translate: (key: string) => string): string => {
    if (filled(client.last_used_at)) {
        return date.diffForHumans(client.last_used_at);
    }

    return translate('mcp.never');
};

const confirmDisconnect = (client: ConnectedClient, keyword: string): void => {
    deleteModal.value?.open({
        url: mcpDisconnect.url({ client: client.client_id }),
        confirmText: keyword,
    });
};
</script>

<template>
    <Head :title="$t('mcp.title')" />

    <SettingsLayout
        :title="$t('mcp.title')"
        :description="$t('mcp.subtitle')"
        :learn-more-url="docsUrl"
        :centered="!hasConnectedClients"
    >
        <template v-if="hasConnectedClients" #actions>
            <Button as-child>
                <Link :href="showIntegration.url('mcp')" data-testid="mcp-connect-app">
                    <IconPlus class="size-4" />
                    {{ $t('mcp.connect_app') }}
                </Link>
            </Button>
        </template>

        <div class="flex flex-col gap-4">
            <p
                v-if="hasConnectedClients"
                class="text-sm text-muted-foreground"
            >
                {{ $t('mcp.connected_description') }}
            </p>
            <ul
                v-if="hasConnectedClients"
                class="flex flex-col gap-2"
            >
                <SettingsListRow
                    v-for="client in connectedRows"
                    :key="client.client_id"
                    :icon="rowIcon(client.brand)"
                    :data-testid="`mcp-connected-client-${client.client_id}`"
                >
                    <template v-if="client.brand" #media>
                        <span
                            class="inline-flex size-10 shrink-0 items-center justify-center rounded-lg bg-muted"
                        >
                            <component
                                :is="client.brand.logo"
                                aria-hidden="true"
                                :class="['size-5 text-foreground', client.brand.logoClass]"
                                :data-testid="`mcp-connected-logo-${client.brand.id}`"
                            />
                        </span>
                    </template>
                    <p
                        class="truncate text-sm leading-tight font-emphasis text-foreground"
                    >
                        {{ client.name }}
                    </p>
                    <p class="text-sm text-muted-foreground">
                        {{ $t('mcp.last_used') }}:
                        {{ lastUsed(client, $t) }}
                    </p>
                    <template v-if="client.can_disconnect" #actions>
                        <DropdownMenu>
                            <DropdownMenuTrigger as-child>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    class="shrink-0 text-muted-foreground data-[state=open]:bg-accent"
                                    :aria-label="client.name"
                                    :data-testid="`mcp-connected-menu-${client.client_id}`"
                                >
                                    <IconDotsVertical class="size-4" />
                                </Button>
                            </DropdownMenuTrigger>
                            <DropdownMenuContent align="end">
                                <DropdownMenuItem
                                    variant="destructive"
                                    :data-testid="`mcp-disconnect-${client.client_id}`"
                                    @click="
                                        confirmDisconnect(
                                            client,
                                            $t('channels.disconnect_modal.keyword'),
                                        )
                                    "
                                >
                                    <IconTrash class="size-4" />
                                    {{ $t('mcp.disconnect') }}
                                </DropdownMenuItem>
                            </DropdownMenuContent>
                        </DropdownMenu>
                    </template>
                </SettingsListRow>
            </ul>

            <EmptyState
                v-else
                :title="$t('mcp.connected_empty_title')"
                :description="$t('mcp.connected_empty')"
                data-testid="mcp-connected-empty"
            >
                <template #illustration>
                    <McpEmptyIllustration />
                </template>
                <template #action>
                    <Button as-child>
                        <Link
                            :href="showIntegration.url('mcp')"
                            data-testid="mcp-connected-empty-connect"
                        >
                            <IconPlus class="size-4" />
                            {{ $t('mcp.connect_app') }}
                        </Link>
                    </Button>
                </template>
            </EmptyState>
        </div>

        <ConfirmDeleteModal
            ref="deleteModal"
            method="delete"
            :title="$t('mcp.disconnect_title')"
            :description="$t('mcp.disconnect_confirm')"
            :action="$t('mcp.disconnect')"
        />
    </SettingsLayout>
</template>
