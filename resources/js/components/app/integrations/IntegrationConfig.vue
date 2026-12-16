<script setup lang="ts">
import { IconChevronDown } from '@tabler/icons-vue';

import McpCopyField from '@/components/app/mcp/McpCopyField.vue';
import {
    Collapsible,
    CollapsibleContent,
    CollapsibleTrigger,
} from '@/components/ui/collapsible';
import { mcpConfigSnippet } from '@/lib/mcpClients';

defineProps<{ mcpUrl: string }>();
</script>

<template>
    <Collapsible class="flex flex-col gap-3">
        <CollapsibleTrigger
            class="group inline-flex items-center gap-1 self-start rounded-sm text-sm text-primary-text outline-none hover:text-primary-text-hover focus-visible:ring-2 focus-visible:ring-ring"
            data-testid="integration-config-toggle"
        >
            {{ $t('integrations.show_config') }}
            <IconChevronDown
                class="size-4 transition-transform group-data-[state=open]:rotate-180"
            />
        </CollapsibleTrigger>
        <CollapsibleContent>
            <McpCopyField
                :label="$t('mcp.config_label')"
                :value="mcpConfigSnippet($t('mcp.connector_name'), mcpUrl)"
                testid="integration-config"
                multiline
            />
        </CollapsibleContent>
    </Collapsible>
</template>
