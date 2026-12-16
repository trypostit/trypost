<script setup lang="ts">
import { Link, router, usePoll } from '@inertiajs/vue3';
import { IconCircleCheck } from '@tabler/icons-vue';
import { onBeforeUnmount, onMounted, watch } from 'vue';

import { Spinner } from '@/components/ui/spinner';
import { fireCelebration } from '@/lib/app/confetti';
import { index as connectedApps } from '@/routes/app/mcp';

const props = defineProps<{ connected: boolean }>();

const { start: startPolling, stop: stopPolling } = usePoll(
    1000,
    { only: ['connected'] },
    { autoStart: !props.connected },
);

let stopConfetti = (): void => {};

/** The user authorizes in another browser tab, so the poll is what notices the connection. */
const celebrateConnection = (isConnected: boolean): void => {
    if (!isConnected) {
        startPolling();

        return;
    }

    stopPolling();
    stopConfetti = fireCelebration();
};

watch(() => props.connected, celebrateConnection);

/** The browser's Back button restores the page as it was left, before the app was disconnected. */
onMounted(() => {
    if (props.connected) {
        router.reload({ only: ['connected'] });
    }
});

onBeforeUnmount(() => {
    stopConfetti();
});
</script>

<template>
    <div
        class="flex min-h-11 flex-wrap items-center justify-between gap-x-3 gap-y-1 rounded-lg bg-muted px-4 py-3 text-sm"
        aria-live="polite"
    >
        <template v-if="connected">
            <span
                class="flex items-center gap-2 text-foreground"
                data-testid="integration-connected"
            >
                <IconCircleCheck class="size-4 shrink-0 text-success" />
                {{ $t('integrations.connected') }}
            </span>
            <Link
                :href="connectedApps.url()"
                class="text-primary-text underline underline-offset-2 hover:text-primary-text-hover"
                data-testid="integration-see-connected"
            >
                {{ $t('integrations.see_connected') }}
            </Link>
        </template>
        <span
            v-else
            class="flex items-center gap-2 text-muted-foreground"
            data-testid="integration-waiting"
        >
            <Spinner class="size-3.5 shrink-0 text-primary-text" />
            {{ $t('mcp.dialog.waiting') }}
        </span>
    </div>
</template>
