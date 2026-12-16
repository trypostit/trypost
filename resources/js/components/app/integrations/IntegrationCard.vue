<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import { IconChevronRight } from '@tabler/icons-vue';
import { computed } from 'vue';

import IntegrationLogo from '@/components/app/integrations/IntegrationLogo.vue';
import { integrationFor, integrationName } from '@/lib/app/integrations';
import { show } from '@/routes/app/integrations';
import type { IntegrationId } from '@/types/app/integration';

const props = defineProps<{ id: IntegrationId }>();

const integration = computed(() => integrationFor(props.id));
</script>

<template>
    <Link
        :href="show.url(id)"
        class="flex items-center gap-3 rounded-xl border border-border bg-card p-4 transition-control outline-none hover:bg-muted focus-visible:ring-2 focus-visible:ring-ring"
        :data-testid="`integration-card-${id}`"
    >
        <IntegrationLogo :integration="integration" />
        <span class="flex min-w-0 flex-1 flex-col gap-1">
            <span
                class="truncate text-sm leading-tight font-emphasis text-foreground"
            >
                {{ integrationName(integration, $t) }}
            </span>
            <span class="text-sm text-muted-foreground">
                {{
                    $t(`integrations.${integration.copyGroup}.tagline`, {
                        name: integrationName(integration, $t),
                    })
                }}
            </span>
        </span>
        <IconChevronRight
            class="size-4 shrink-0 text-muted-foreground rtl:-scale-x-100"
        />
    </Link>
</template>
