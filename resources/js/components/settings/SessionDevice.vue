<script setup lang="ts">
import { computed } from 'vue';

import { filled } from '@/lib/helpers';
import {
    browserIconUrl,
    isMonochromeOsIcon,
    osIconUrl,
    parseBrowserName,
    parseOsName,
} from '@/lib/userAgent';

const props = withDefaults(
    defineProps<{
        userAgent: string | null;
        showBrowserIcon?: boolean;
        osIconTestId?: string;
    }>(),
    { showBrowserIcon: true, osIconTestId: undefined },
);

const browserName = computed(() => parseBrowserName(props.userAgent));
const osName = computed(() => parseOsName(props.userAgent));
const browserIcon = computed(() => browserIconUrl(props.userAgent));
const osIcon = computed(() => osIconUrl(props.userAgent));

const osIconClass = computed((): string => {
    if (isMonochromeOsIcon(props.userAgent)) {
        return 'size-4 shrink-0 object-contain dark:invert';
    }

    return 'size-4 shrink-0 object-contain';
});
</script>

<template>
    <span class="flex min-w-0 items-center gap-1.5 text-sm leading-tight text-foreground">
        <img
            v-if="showBrowserIcon"
            :src="browserIcon"
            alt=""
            class="size-4 shrink-0 object-contain"
        />
        <span class="truncate font-emphasis">{{ browserName }}</span>
        <template v-if="filled(osName)">
            <span class="text-muted-foreground">{{ $t('settings.profile.sessions.on') }}</span>
            <img :src="osIcon" alt="" :class="osIconClass" :data-testid="osIconTestId" />
            <span class="truncate text-muted-foreground">{{ osName }}</span>
        </template>
    </span>
</template>
