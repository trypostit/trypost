<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs';
import { useWorkspaceAbilities } from '@/composables/app/useWorkspaceAbilities';
import { index as shareLinksIndex } from '@/routes/app/share-links';
import { channels as channelsSettings } from '@/routes/app/workspace';

defineProps<{
    current: 'channels' | 'links';
}>();

const { canManageAccounts } = useWorkspaceAbilities();
</script>

<template>
    <Tabs v-if="canManageAccounts" :model-value="current">
        <TabsList variant="line" data-testid="channels-tabs">
            <TabsTrigger value="channels" as-child>
                <Link
                    :href="channelsSettings.url()"
                    data-testid="channels-tab-channels"
                >
                    {{ $t('share_links.manage.tab_channels') }}
                </Link>
            </TabsTrigger>
            <TabsTrigger value="links" as-child>
                <Link
                    :href="shareLinksIndex.url()"
                    data-testid="channels-tab-links"
                >
                    {{ $t('share_links.manage.tab_links') }}
                </Link>
            </TabsTrigger>
        </TabsList>
    </Tabs>
</template>
