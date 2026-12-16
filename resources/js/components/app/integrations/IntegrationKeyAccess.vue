<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

import { useWorkspaceAbilities } from '@/composables/app/useWorkspaceAbilities';
import { index as apiKeys } from '@/routes/app/api-keys';

defineProps<{ name: string }>();

const { canManageWorkspace } = useWorkspaceAbilities();
</script>

<template>
    <Link
        v-if="canManageWorkspace"
        :href="apiKeys.url()"
        class="self-start text-sm text-primary-text underline underline-offset-2 hover:text-primary-text-hover"
        data-testid="integration-manage-keys"
    >
        {{ $t('integrations.manage_keys') }}
    </Link>
    <p
        v-else
        class="rounded-lg bg-muted px-3 py-2 text-sm text-foreground"
        data-testid="integration-key-admin-only"
    >
        {{ $t('integrations.key_admin_only', { name }) }}
    </p>
</template>
