<script setup lang="ts">
import ChannelAvatar from '@/components/app/ChannelAvatar.vue';
import { useAvatarFallback } from '@/composables/app/inbox/useAvatarFallback';
import { filled } from '@/lib/helpers';
import type { InboxChannel } from '@/types/app/inbox';

const props = defineProps<{
    channel: InboxChannel;
    testId: string;
}>();

const { avatarSrc } = useAvatarFallback();

const avatarName = (): string => {
    if (filled(props.channel.display_name)) {
        return props.channel.display_name;
    }

    return props.channel.username;
};
</script>

<template>
    <div
        class="flex min-w-0 flex-wrap items-center gap-3 rounded-lg bg-warning/15 px-4 py-3"
        role="status"
        :data-testid="testId"
    >
        <ChannelAvatar
            :platform="channel.platform"
            :name="avatarName()"
            :src="avatarSrc(channel.avatar_url)"
            :size="28"
            ring="card"
        />
        <div class="min-w-0 flex-1 text-sm">
            <slot />
        </div>
        <div
            v-if="$slots.actions"
            class="flex shrink-0 items-center justify-end gap-2 max-sm:w-full"
        >
            <slot name="actions" />
        </div>
    </div>
</template>
