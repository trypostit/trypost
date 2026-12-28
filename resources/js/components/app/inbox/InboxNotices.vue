<script setup lang="ts">
import { computed } from 'vue';

import ChannelAvatar from '@/components/app/ChannelAvatar.vue';
import InboxReconnectRow from '@/components/app/inbox/InboxReconnectRow.vue';
import InboxSyncErrorRow from '@/components/app/inbox/InboxSyncErrorRow.vue';
import WarningLine from '@/components/app/WarningLine.vue';
import WarningLink from '@/components/app/WarningLink.vue';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { useAvatarFallback } from '@/composables/app/inbox/useAvatarFallback';
import { useInboxReconnect } from '@/composables/app/inbox/useInboxReconnect';
import { useWorkspaceAbilities } from '@/composables/app/useWorkspaceAbilities';
import { inboxChannelName } from '@/lib/app/inbox/channels';
import { reconnectLineKey, syncErrorTitleKey } from '@/lib/app/inbox/notices';
import { filled } from '@/lib/helpers';
import type {
    InboxChannel,
    InboxChannelNotice,
    InboxSyncError,
    InboxTab,
} from '@/types/app/inbox';

type ReconnectNotice = Extract<InboxChannelNotice, { type: 'reconnect' }>;

interface NoticeLine {
    key: string;
    count: number;
    replacements: Record<string, string>;
}

const MAX_AVATARS = 5;

const props = defineProps<{
    tab: InboxTab;
    notices: InboxChannelNotice[];
}>();

const emit = defineEmits<{
    dismiss: [channel: InboxChannel, error: InboxSyncError];
}>();

const { canManageAccounts } = useWorkspaceAbilities();
const { reconnect } = useInboxReconnect();
const { avatarSrc } = useAvatarFallback();

const isReconnectNotice = (
    notice: InboxChannelNotice,
): notice is ReconnectNotice => {
    return notice.type === 'reconnect';
};

const singleNotice = computed((): InboxChannelNotice | null => {
    if (props.notices.length !== 1) {
        return null;
    }

    return props.notices[0];
});

const singleReconnect = computed((): ReconnectNotice | null => {
    const notice = singleNotice.value;

    if (notice === null) {
        return null;
    }

    if (!isReconnectNotice(notice)) {
        return null;
    }

    return notice;
});

/** One channel to reconnect is reconnected from the line itself, by someone who can. */
const inlineReconnectChannel = computed((): InboxChannel | null => {
    if (!canManageAccounts.value) {
        return null;
    }

    if (singleReconnect.value === null) {
        return null;
    }

    return singleReconnect.value.channel;
});

const showsChannelsLink = computed((): boolean => {
    if (singleReconnect.value === null) {
        return true;
    }

    return false;
});

const linkKey = computed((): string => {
    if (props.notices.length === 1) {
        return 'inbox.notices.see_details';
    }

    return 'inbox.notices.see_channels';
});

const showsAvatars = computed(() => props.notices.length > 1);

const avatarNotices = computed(() => props.notices.slice(0, MAX_AVATARS));

const hiddenAvatarCount = computed(() => props.notices.length - MAX_AVATARS);

const hasHiddenAvatars = computed(() => hiddenAvatarCount.value > 0);

const singleReconnectLine = (notice: ReconnectNotice): NoticeLine => {
    const name = inboxChannelName(notice.channel);

    if (!canManageAccounts.value) {
        return {
            key: 'inbox.notices.reconnect_one_member',
            count: 1,
            replacements: { name },
        };
    }

    return {
        key: reconnectLineKey(notice.channel, notice.reason),
        count: 1,
        replacements: { name },
    };
};

const manyKey = (): string => {
    if (!props.notices.every(isReconnectNotice)) {
        return 'inbox.notices.attention_many';
    }

    if (!canManageAccounts.value) {
        return 'inbox.notices.reconnect_many_member';
    }

    return 'inbox.notices.reconnect_many';
};

const line = computed((): NoticeLine => {
    const notice = singleNotice.value;

    if (notice === null) {
        const count = props.notices.length;

        return {
            key: manyKey(),
            count,
            replacements: { count: String(count) },
        };
    }

    if (isReconnectNotice(notice)) {
        return singleReconnectLine(notice);
    }

    return {
        key: syncErrorTitleKey(notice.error, props.tab),
        count: 1,
        replacements: { name: inboxChannelName(notice.channel) },
    };
});

const avatarName = (channel: InboxChannel): string => {
    if (filled(channel.display_name)) {
        return channel.display_name;
    }

    return channel.username;
};

const reconnectSingleChannel = (): void => {
    if (inlineReconnectChannel.value === null) {
        return;
    }

    reconnect(inlineReconnectChannel.value);
};

const dismiss = (channel: InboxChannel, error: InboxSyncError): void => {
    emit('dismiss', channel, error);
};
</script>

<template>
    <WarningLine data-testid="inbox-notices">
        <span data-testid="inbox-notices-text">
            {{ $tChoice(line.key, line.count, line.replacements) }}
        </span>
        <span
            v-if="showsAvatars"
            class="mx-1.5 inline-flex -space-x-1.5 align-middle"
            aria-hidden="true"
            data-testid="inbox-notices-avatars"
        >
            <ChannelAvatar
                v-for="notice in avatarNotices"
                :key="notice.channel.id"
                :platform="notice.channel.platform"
                :name="avatarName(notice.channel)"
                :src="avatarSrc(notice.channel.avatar_url)"
                :size="20"
                shape="round"
                :badge="false"
                :reserve-space="false"
                avatar-class="border border-background"
            />
            <span
                v-if="hasHiddenAvatars"
                class="relative flex size-5 shrink-0 items-center justify-center rounded-full border border-background bg-muted text-[10px] font-medium text-muted-foreground"
                data-testid="inbox-notices-more"
            >
                +{{ hiddenAvatarCount }}
            </span>
        </span>
        <template v-if="inlineReconnectChannel">
            ·
            <WarningLink
                :data-testid="`inbox-reconnect-button-${inlineReconnectChannel.id}`"
                @click="reconnectSingleChannel"
            >
                {{ $t('inbox.reconnect.button') }}
            </WarningLink>
        </template>
        <Popover v-if="showsChannelsLink">
            ·
            <PopoverTrigger as-child>
                <WarningLink data-testid="inbox-notices-link">
                    {{ $t(linkKey) }}
                </WarningLink>
            </PopoverTrigger>
            <PopoverContent
                align="start"
                class="w-[min(24rem,calc(100vw-2rem))] p-0"
                data-testid="inbox-notices-popover"
            >
                <ul
                    class="max-h-80 divide-y divide-border overflow-y-auto overscroll-contain"
                    data-testid="inbox-notices-list"
                >
                    <template
                        v-for="notice in notices"
                        :key="notice.channel.id"
                    >
                        <InboxReconnectRow
                            v-if="isReconnectNotice(notice)"
                            :channel="notice.channel"
                        />
                        <InboxSyncErrorRow
                            v-else
                            :channel="notice.channel"
                            :error="notice.error"
                            @dismiss="dismiss"
                        />
                    </template>
                </ul>
            </PopoverContent>
        </Popover>
    </WarningLine>
</template>
