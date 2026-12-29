<script setup lang="ts">
import { Deferred } from '@inertiajs/vue3';
import { IconMessages } from '@tabler/icons-vue';

import InboxScoreBadge from '@/components/app/inbox/InboxScoreBadge.vue';
import HeaderTitle from '@/components/HeaderTitle.vue';
import { Skeleton } from '@/components/ui/skeleton';
import type { InboxChannel, InboxScore } from '@/types/app/inbox';

defineProps<{
    hasInboxChannels: boolean;
    inboxScore?: InboxScore;
    channels: InboxChannel[];
    channelIds: string[];
}>();
</script>

<template>
    <HeaderTitle :icon="IconMessages">
        <div class="flex min-w-0 items-center gap-2">
            <h1
                class="truncate font-heading text-xl leading-tight font-medium text-foreground"
                data-testid="header-title"
            >
                {{ $t('inbox.title') }}
            </h1>
            <Deferred v-if="hasInboxChannels" data="inboxScore">
                <template #fallback>
                    <Skeleton
                        class="h-4 w-28"
                        data-testid="inbox-score-skeleton"
                    />
                </template>
                <InboxScoreBadge
                    v-if="inboxScore"
                    :score="inboxScore"
                    :channels="channels"
                    :channel-ids="channelIds"
                />
            </Deferred>
        </div>
    </HeaderTitle>
</template>
