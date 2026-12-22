<script setup lang="ts">
import { IconCheck, IconCopy } from '@tabler/icons-vue';

import IntegrationExampleFlow from '@/components/app/integrations/IntegrationExampleFlow.vue';
import { Button } from '@/components/ui/button';
import {
    integrationExampleKey,
    integrationExamplesHintKey,
} from '@/lib/app/integrations';
import type { Integration } from '@/types/app/integration';

defineProps<{ integration: Integration }>();
</script>

<template>
    <section class="flex flex-col gap-4">
        <div>
            <h2 class="text-base font-medium text-foreground">
                {{ $t('integrations.examples') }}
            </h2>
            <p class="mt-1 text-sm text-muted-foreground">
                {{ $t(integrationExamplesHintKey(integration)) }}
            </p>
        </div>
        <ul class="grid gap-3 sm:grid-cols-2">
            <li
                v-for="example in integration.examples"
                :key="example.key"
                class="flex flex-col gap-3 rounded-xl border border-border bg-card p-4 text-sm leading-5 text-foreground"
                :data-testid="`integration-example-${example.key}`"
            >
                <IntegrationExampleFlow
                    v-if="example.app"
                    :app="example.app"
                    :starts-in-try-post="example.startsInTryPost"
                />
                {{ $t(integrationExampleKey(integration, example.key)) }}
                <Button
                    v-if="integration.hasPrompts"
                    v-slot="{ copied }"
                    :copy="$t(integrationExampleKey(integration, example.key))"
                    variant="secondary"
                    size="sm"
                    class="mt-auto h-7 self-start"
                    :data-testid="`integration-example-${example.key}-copy`"
                >
                    <template v-if="copied">
                        <IconCheck class="size-3.5 text-green-500" />
                        {{ $t('mcp.copied') }}
                    </template>
                    <template v-else>
                        <IconCopy class="size-3.5" />
                        {{ $t('mcp.copy') }}
                    </template>
                </Button>
            </li>
        </ul>
    </section>
</template>
