<script setup lang="ts">
import { Head } from '@inertiajs/vue3';

import IntegrationCard from '@/components/app/integrations/IntegrationCard.vue';
import SettingsLayout from '@/layouts/SettingsLayout.vue';
import type { IntegrationId } from '@/types/app/integration';

defineProps<{ integrations: IntegrationId[] }>();
</script>

<template>
    <Head :title="$t('integrations.title')" />

    <SettingsLayout
        :title="$t('integrations.title')"
        :description="$t('integrations.description')"
    >
        <div class="grid gap-3 sm:grid-cols-2">
            <IntegrationCard v-for="id in integrations" :id="id" :key="id" />
        </div>
    </SettingsLayout>
</template>
