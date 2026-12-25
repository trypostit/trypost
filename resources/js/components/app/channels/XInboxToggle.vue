<script setup lang="ts">
import { IconExternalLink } from '@tabler/icons-vue';

import XReadsBalanceNotice from '@/components/app/channels/XReadsBalanceNotice.vue';
import { Switch } from '@/components/ui/switch';
import { useUnfundedXReads } from '@/composables/app/channels/useUnfundedXReads';
import { useXInbox } from '@/composables/app/channels/useXInbox';
import { BALANCE_DOCS_URL } from '@/lib/app/docs';
import type { XInboxChannel } from '@/types/app/x-inbox';

const props = defineProps<{
    channel: XInboxChannel;
    unfunded: boolean;
}>();

const { enabled, isSaving, setEnabled } = useXInbox(() => props.channel);

const unfundedXWallet = useUnfundedXReads(
    () => props.unfunded,
    () => enabled.value,
);
</script>

<template>
    <section
        class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between"
        data-testid="x-inbox-toggle"
    >
        <div class="min-w-0 md:max-w-[707px]">
            <h2 class="text-base leading-5 font-emphasis text-foreground">
                {{ $t('channels.x_inbox.title') }}
            </h2>
            <p
                class="text-sm text-muted-foreground"
                data-testid="x-inbox-description"
            >
                {{ $t('channels.x_inbox.description') }}
                <a
                    :href="BALANCE_DOCS_URL"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex items-center gap-1 text-primary-text underline underline-offset-2 hover:text-primary-text-hover"
                    data-testid="x-inbox-learn-more"
                >
                    {{ $t('common.learn_more') }}
                    <IconExternalLink class="size-3.5" />
                </a>
            </p>
            <p
                v-if="!channel.can_toggle_x_inbox"
                class="mt-2 text-sm text-muted-foreground"
                data-testid="x-inbox-owner-only"
            >
                {{ $t('channels.x_inbox.owner_only') }}
            </p>
            <XReadsBalanceNotice
                v-if="unfundedXWallet"
                copy-group="channels.x_inbox.unfunded"
                test-id-prefix="x-inbox-unfunded"
                unfunded-prop="xInboxReadsUnfunded"
                class="mt-2"
                :wallet="unfundedXWallet"
            />
        </div>

        <Switch
            v-if="channel.can_toggle_x_inbox"
            :model-value="enabled"
            :disabled="isSaving"
            :aria-label="$t('channels.x_inbox.title')"
            data-testid="x-inbox-toggle-switch"
            @update:model-value="setEnabled"
        />
    </section>
</template>
