<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { computed } from 'vue';

import PlatformLogo from '@/components/PlatformLogo.vue';
import { channelDisplayName } from '@/lib/admin/channels';
import { filled } from '@/lib/helpers';
import { show as userShow } from '@/routes/admin/users';
import type { AdminPost } from '@/types/admin/posts';

const props = defineProps<{
    post: AdminPost;
}>();

const channelLabel = computed((): string => channelDisplayName(props.post.channel_name, props.post.platform));
</script>

<template>
    <div class="flex min-w-0 items-start gap-3">
        <PlatformLogo :platform="post.platform" size="xs" class="mt-0.5" />
        <div class="grid min-w-0">
            <span class="truncate text-sm font-emphasis text-foreground">{{ channelLabel }}</span>
            <span class="truncate text-xs text-muted-foreground">{{ post.workspace_name }}</span>
            <Link
                v-if="filled(post.owner_id)"
                :href="userShow.url(post.owner_id)"
                class="truncate text-xs text-muted-foreground underline-offset-2 hover:text-foreground hover:underline"
                >{{ post.owner_name }}</Link
            >
        </div>
    </div>
</template>
