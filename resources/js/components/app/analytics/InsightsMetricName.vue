<script setup lang="ts">
import { IconThumbUp } from '@tabler/icons-vue';

import { useYouTubeInsights } from '@/composables/app/insights/useYouTubeInsights';

defineProps<{
    label: string;
}>();

const { nameKey, isLikes } = useYouTubeInsights();
</script>

<template>
    <span class="inline-flex min-w-0 items-center gap-1">
        <IconThumbUp
            v-if="isLikes(label)"
            class="size-4 shrink-0"
            aria-hidden="true"
            data-testid="like-icon"
        />
        <span class="truncate">{{ $t(nameKey(label)) }}</span>
    </span>
</template>
