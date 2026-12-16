<script setup lang="ts">
import IntegrationConfig from '@/components/app/integrations/IntegrationConfig.vue';
import IntegrationKeyAccess from '@/components/app/integrations/IntegrationKeyAccess.vue';
import IntegrationOpenButton from '@/components/app/integrations/IntegrationOpenButton.vue';
import McpConnectorFields from '@/components/app/mcp/McpConnectorFields.vue';
import McpCopyField from '@/components/app/mcp/McpCopyField.vue';
import { N8N_PACKAGE } from '@/lib/app/integrations';
import type { IntegrationStepAction } from '@/types/app/integration';

const props = defineProps<{
    action: IntegrationStepAction;
    name: string;
    mcpUrl: string;
    openUrl?: string;
}>();

const isAction = (candidate: IntegrationStepAction): boolean => {
    if (props.action === candidate) {
        return true;
    }

    return false;
};
</script>

<template>
    <IntegrationKeyAccess v-if="isAction('key_access')" :name="name" />

    <McpConnectorFields
        v-else-if="isAction('connector')"
        :mcp-url="mcpUrl"
        testid="integration-connector"
    />

    <IntegrationConfig
        v-else-if="isAction('config')"
        :mcp-url="mcpUrl"
    />

    <McpCopyField
        v-else-if="isAction('package')"
        :label="$t('integrations.package')"
        :value="N8N_PACKAGE"
        testid="integration-package"
        ltr
    />

    <IntegrationOpenButton
        v-else-if="isAction('open')"
        :name="name"
        :href="openUrl"
        variant="outline"
        class="self-start"
    />
</template>
