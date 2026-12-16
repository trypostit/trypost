<script setup lang="ts">
import McpCopyField from '@/components/app/mcp/McpCopyField.vue';

defineProps<{ mcpUrl: string; testid: string }>();
</script>

<template>
    <div class="flex flex-col gap-3">
        <McpCopyField
            :label="$t('mcp.name_label')"
            :value="$t('mcp.connector_name')"
            :testid="`${testid}-name`"
        />
        <McpCopyField
            :label="$t('mcp.url_label')"
            :value="mcpUrl"
            :testid="`${testid}-url`"
            ltr
        />
    </div>
</template>
