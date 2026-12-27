<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

import ChannelAvatar from '@/components/app/ChannelAvatar.vue';
import { Button } from '@/components/ui/button';
import { useAvatarFallback } from '@/composables/app/inbox/useAvatarFallback';
import { useNetworkConnect } from '@/composables/app/useNetworkConnect';
import { useWorkspaceAbilities } from '@/composables/app/useWorkspaceAbilities';
import { inboxChannelName } from '@/lib/app/inbox/channels';
import { filled } from '@/lib/helpers';
import type { InboxChannel, InboxTab } from '@/types/app/inbox';
import type { AvailablePlatform } from '@/types/app/social-account';
import { Platform } from '@/types/platform';

const props = withDefaults(
    defineProps<{
        channel: InboxChannel;
        mentions?: boolean;
        messages?: boolean;
        tab?: InboxTab;
    }>(),
    { mentions: false, messages: false, tab: 'comments' },
);

const channelName = computed(() => inboxChannelName(props.channel));

const avatarName = computed((): string => {
    if (filled(props.channel.display_name)) {
        return props.channel.display_name;
    }

    return props.channel.username;
});

const isMentionsTab = computed((): boolean => {
    if (props.mentions) {
        return true;
    }

    return props.tab === 'mentions';
});

const messagesDescriptionKey = computed((): string => {
    if (props.channel.platform === Platform.Bluesky) {
        return 'inbox.reconnect.bluesky_messages_description';
    }

    return 'inbox.reconnect.messages_description';
});

/** A channel that lost access says what the open tab cannot show. */
const titleKey = computed(() => {
    if (props.messages) {
        return 'inbox.reconnect.messages_title';
    }

    if (isMentionsTab.value) {
        return 'inbox.mentions.reconnect_title';
    }

    return 'inbox.reconnect.title';
});

/** What reconnecting brings back on the open tab, said to the admin who can do it. */
const descriptionKey = computed(() => {
    if (isMentionsTab.value) {
        return 'inbox.mentions.reconnect_description';
    }

    if (props.tab === 'messages') {
        return 'inbox.reconnect.description_messages';
    }

    return 'inbox.reconnect.description';
});

const page = usePage();
const { avatarSrc } = useAvatarFallback();
const { canManageAccounts } = useWorkspaceAbilities();
const { startConnect } = useNetworkConnect(
    () => (page.props.connectablePlatforms as AvailablePlatform[]) ?? [],
);

const reconnectChannel = (): void => {
    startConnect(props.channel.platform, props.channel.id);
};
</script>

<template>
    <div
        class="flex min-w-0 flex-wrap items-center gap-3 rounded-lg border border-border bg-warning/10 px-4 py-3"
        :data-testid="`inbox-reconnect-${channel.id}`"
    >
        <ChannelAvatar
            :platform="channel.platform"
            :name="avatarName"
            :src="avatarSrc(channel.avatar_url)"
            :size="28"
            ring="card"
        />
        <div class="min-w-0 flex-1">
            <p class="text-sm font-medium text-foreground" :data-testid="`inbox-reconnect-title-${channel.id}`">
                {{ $t(titleKey, { name: channelName }) }}
            </p>
            <template v-if="canManageAccounts">
                <p
                    v-if="messages"
                    class="text-sm text-muted-foreground"
                    :data-testid="`inbox-reconnect-messages-${channel.id}`"
                >
                    {{ $t(messagesDescriptionKey) }}
                </p>
                <p
                    v-else
                    class="text-sm text-muted-foreground"
                    :data-testid="`inbox-reconnect-description-${channel.id}`"
                >
                    {{ $t(descriptionKey) }}
                </p>
            </template>
            <p
                v-else
                class="text-sm text-muted-foreground"
            >
                {{ $t('inbox.reconnect.member_description') }}
            </p>
        </div>
        <Button
            v-if="canManageAccounts"
            variant="outline"
            :data-testid="`inbox-reconnect-button-${channel.id}`"
            @click="reconnectChannel"
        >
            {{ $t('inbox.reconnect.button') }}
        </Button>
    </div>
</template>
