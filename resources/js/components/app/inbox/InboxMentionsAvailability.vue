<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { IconAt } from '@tabler/icons-vue';
import { computed } from 'vue';

import PlatformLogo from '@/components/PlatformLogo.vue';
import { useNetworkConnect } from '@/composables/app/useNetworkConnect';
import { useWorkspaceAbilities } from '@/composables/app/useWorkspaceAbilities';
import { getPlatformLabel } from '@/composables/usePlatformLogo';
import type { InboxMentionNetwork } from '@/types/app/inbox';
import type { AvailablePlatform } from '@/types/app/social-account';

defineProps<{
    networks: InboxMentionNetwork[];
}>();

const page = usePage();
const { canManageAccounts } = useWorkspaceAbilities();
const { startConnect } = useNetworkConnect(
    () => (page.props.connectablePlatforms as AvailablePlatform[]) ?? [],
);

const tileClass = computed((): string => {
    if (canManageAccounts.value) {
        return 'border-border-strong text-foreground hover:bg-accent';
    }

    return 'cursor-default border-border';
});

const connectNetwork = (network: InboxMentionNetwork): void => {
    if (!canManageAccounts.value) {
        return;
    }

    startConnect(network.platform);
};
</script>

<template>
    <div
        class="mx-auto flex w-full max-w-[685px] flex-col items-center pt-4 pb-6 text-center"
        data-testid="inbox-mentions-availability"
    >
        <div class="flex flex-col items-center gap-4 p-4">
            <div
                class="flex size-12 items-center justify-center rounded-full bg-muted text-muted-foreground"
                aria-hidden="true"
            >
                <IconAt class="size-6" stroke-width="1.75" />
            </div>
            <h2
                class="max-w-[406px] font-heading text-base font-medium text-foreground"
            >
                {{ $t('inbox.mentions.availability_title') }}
            </h2>
        </div>

        <div
            class="flex w-full flex-col items-center gap-4 rounded-xl border border-border bg-card p-4"
        >
            <p class="text-sm text-muted-foreground">
                {{ $t('inbox.mentions.availability_description') }}
            </p>
            <ul class="flex w-full flex-wrap justify-center gap-y-4">
                <li
                    v-for="network in networks"
                    :key="network.platform"
                    class="flex w-[130px] flex-col items-center gap-2 px-2"
                    :data-testid="`inbox-mentions-network-${network.platform}`"
                >
                    <button
                        type="button"
                        class="flex size-12 items-center justify-center rounded-full border border-dashed transition-control focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring"
                        :class="tileClass"
                        :disabled="!canManageAccounts"
                        :aria-label="
                            $t('inbox.mentions.connect', {
                                network: getPlatformLabel(network.platform),
                            })
                        "
                        :data-testid="`inbox-mentions-connect-${network.platform}`"
                        @click="connectNetwork(network)"
                    >
                        <PlatformLogo
                            :platform="network.platform"
                            :size="24"
                            plain
                        />
                    </button>
                    <span class="text-sm font-medium text-foreground">{{
                        getPlatformLabel(network.platform)
                    }}</span>
                </li>
            </ul>
        </div>
    </div>
</template>
