<script setup lang="ts">
import IntegrationConfig from '@/components/app/integrations/IntegrationConfig.vue';
import IntegrationKeyAccess from '@/components/app/integrations/IntegrationKeyAccess.vue';
import IntegrationOpenButton from '@/components/app/integrations/IntegrationOpenButton.vue';
import McpCopyField from '@/components/app/mcp/McpCopyField.vue';
import { N8N_PACKAGE } from '@/lib/app/integrations';
import type { IntegrationStepAction } from '@/types/app/integration';

defineProps<{
    action: IntegrationStepAction;
    name: string;
    mcpUrl: string;
    baseUrl: string;
    openUrl?: string;
}>();
</script>

<template>
    <IntegrationKeyAccess v-if="action === 'key_access'" :name="name" />

    <div v-else-if="action === 'connector'" class="flex flex-col gap-3">
        <McpCopyField
            :label="$t('mcp.name_label')"
            :value="$t('mcp.connector_name')"
            testid="integration-connector-name"
        />
        <McpCopyField
            :label="$t('mcp.url_label')"
            :value="mcpUrl"
            testid="integration-connector-url"
            ltr
        />
    </div>

    <IntegrationConfig
        v-else-if="action === 'config'"
        :mcp-url="mcpUrl"
    />

    <McpCopyField
        v-else-if="action === 'package'"
        :label="$t('integrations.package')"
        :value="N8N_PACKAGE"
        testid="integration-package"
        ltr
    />

    <McpCopyField
        v-else-if="action === 'base_url'"
        :label="$t('integrations.base_url')"
        :value="baseUrl"
        testid="integration-base-url"
        ltr
    />

    <IntegrationOpenButton
        v-else-if="action === 'open'"
        :name="name"
        :href="openUrl"
        variant="outline"
        class="self-start"
    />
</template>
