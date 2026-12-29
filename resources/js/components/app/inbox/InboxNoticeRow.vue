<script setup lang="ts">
import { computed } from 'vue';

import ChannelAvatar from '@/components/app/ChannelAvatar.vue';
import { useAvatarFallback } from '@/composables/app/inbox/useAvatarFallback';
import { inboxChannelHandle } from '@/lib/app/inbox/channels';
import { blank } from '@/lib/helpers';
import { channelName } from '@/types/app/channel';
import type { InboxChannel } from '@/types/app/inbox';

const props = defineProps<{
    channel: InboxChannel;
}>();

const { avatarSrc } = useAvatarFallback();

/** A channel known only by its handle already shows it as its name. */
const handle = computed((): string | null => {
    if (blank(props.channel.display_name)) {
        return null;
    }

    return inboxChannelHandle(props.channel);
});
</script>

<template>
    <li
        class="flex min-w-0 items-center gap-2 px-3 py-2"
        :data-testid="`inbox-notice-row-${channel.id}`"
    >
        <ChannelAvatar
            :platform="channel.platform"
            :src="avatarSrc(channel.avatar_url)"
            :name="channelName(channel)"
            :size="28"
            ring="popover"
        />
        <div class="min-w-0 flex-1 text-sm leading-tight">
            <p
                class="truncate font-medium text-foreground"
                :data-testid="`inbox-notice-name-${channel.id}`"
            >
                {{ channelName(channel) }}
            </p>
            <p
                v-if="handle"
                class="truncate text-xs text-muted-foreground"
                :data-testid="`inbox-notice-handle-${channel.id}`"
            >
                {{ handle }}
            </p>
            <slot />
        </div>
        <div v-if="$slots.actions" class="flex shrink-0 items-center gap-1">
            <slot name="actions" />
        </div>
    </li>
</template>
