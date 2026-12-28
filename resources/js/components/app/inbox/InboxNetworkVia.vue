<script setup lang="ts">
import { computed } from 'vue';

import PlatformLogo from '@/components/PlatformLogo.vue';
import { getPlatformLabel } from '@/composables/usePlatformLogo';
import { Platform, type PlatformValue } from '@/types/platform';

const props = defineProps<{
    label: string;
    platform: PlatformValue;
}>();

const showsNetworkName = computed(() => props.platform !== Platform.X);
</script>

<template>
    <span
        class="inline-flex min-w-0 items-center gap-1"
        data-testid="inbox-card-via"
    >
        <span class="truncate">{{ label }}</span>
        <PlatformLogo
            :size="14"
            :title="null"
            :platform="platform"
            class="shrink-0"
        />
        <span v-if="showsNetworkName" class="truncate">{{
            getPlatformLabel(platform)
        }}</span>
    </span>
</template>
