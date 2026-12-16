<script setup lang="ts">
import { IconPlus } from '@tabler/icons-vue';
import { ref } from 'vue';

import ApiKeyGeneratedDialog from '@/components/app/api-keys/ApiKeyGeneratedDialog.vue';
import CreateApiKeyDialog from '@/components/app/api-keys/CreateApiKeyDialog.vue';
import { Button } from '@/components/ui/button';
import { useGeneratedApiKey } from '@/composables/app/useGeneratedApiKey';
import { useWorkspaceAbilities } from '@/composables/app/useWorkspaceAbilities';

const { canManageWorkspace } = useWorkspaceAbilities();
const { generatedKey, generatedDialogOpen, onGeneratedDialogChange } =
    useGeneratedApiKey();

const createDialogOpen = ref(false);

const openCreateDialog = (): void => {
    createDialogOpen.value = true;
};
</script>

<template>
    <div v-if="canManageWorkspace" class="contents">
        <Button
            type="button"
            data-testid="integration-create-key"
            @click="openCreateDialog"
        >
            <IconPlus class="size-4" />
            {{ $t('settings.api_keys.create') }}
        </Button>

        <CreateApiKeyDialog v-model:open="createDialogOpen" />
        <ApiKeyGeneratedDialog
            v-if="generatedKey"
            :open="generatedDialogOpen"
            :api-key="generatedKey"
            @update:open="onGeneratedDialogChange"
        />
    </div>
</template>
