<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { IconChevronLeft, IconExternalLink } from '@tabler/icons-vue';
import { computed } from 'vue';

import IntegrationApiKeyButton from '@/components/app/integrations/IntegrationApiKeyButton.vue';
import IntegrationConnectionStatus from '@/components/app/integrations/IntegrationConnectionStatus.vue';
import IntegrationExamples from '@/components/app/integrations/IntegrationExamples.vue';
import IntegrationHero from '@/components/app/integrations/IntegrationHero.vue';
import IntegrationOpenButton from '@/components/app/integrations/IntegrationOpenButton.vue';
import IntegrationSteps from '@/components/app/integrations/IntegrationSteps.vue';
import HeaderTitle from '@/components/HeaderTitle.vue';
import SettingsLayout from '@/layouts/SettingsLayout.vue';
import {
    integrationFor,
    integrationName,
} from '@/lib/app/integrations';
import { filled } from '@/lib/helpers';
import { index } from '@/routes/app/integrations';
import type { IntegrationId } from '@/types/app/integration';

const props = defineProps<{
    integration: IntegrationId;
    mcpUrl: string;
    /** How many of the user's connected apps count for this page; null when it uses an API key. */
    connections: number | null;
}>();

const details = computed(() => integrationFor(props.integration));

const isConnected = computed((): boolean => {
    if (filled(props.connections)) {
        return props.connections > 0;
    }

    return false;
});

const usesApiKey = computed((): boolean => {
    if (details.value.mainAction === 'api_key') {
        return true;
    }

    return false;
});

const opensInApp = computed((): boolean => {
    if (details.value.mainAction === 'open') {
        return true;
    }

    return false;
});
</script>

<template>
    <Head :title="integrationName(details, $t)" />

    <SettingsLayout>
        <div
            class="mx-auto flex w-full max-w-[664px] flex-col gap-8 px-4 pt-2 pb-16 md:px-8 md:pt-10"
            data-testid="integration-page"
        >
            <header class="flex flex-col gap-5">
                <Link
                    :href="index.url()"
                    class="-ms-1 inline-flex items-center gap-1 self-start rounded-md text-sm text-muted-foreground outline-none hover:text-foreground focus-visible:ring-2 focus-visible:ring-ring"
                    data-testid="integration-back"
                >
                    <IconChevronLeft class="size-4 rtl:-scale-x-100" />
                    {{ $t('integrations.title') }}
                </Link>
                <IntegrationHero
                    :integration="details"
                    :connected="isConnected"
                />
                <div
                    class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between"
                    data-testid="integration-header"
                >
                    <HeaderTitle :title="integrationName(details, $t)" />
                    <IntegrationApiKeyButton v-if="usesApiKey" />
                    <IntegrationOpenButton
                        v-else-if="opensInApp"
                        :name="integrationName(details, $t)"
                        :href="details.openUrl"
                    />
                </div>
                <p class="-mt-2 text-sm leading-6 text-muted-foreground">
                    {{
                        $t(`integrations.${details.copyGroup}.intro`, {
                            name: integrationName(details, $t),
                        })
                    }}
                </p>
                <IntegrationConnectionStatus
                    v-if="filled(connections)"
                    :connections="connections"
                />
            </header>

            <section class="flex flex-col gap-4">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-base font-medium text-foreground">
                        {{ $t('integrations.setup') }}
                    </h2>
                    <a
                        v-if="filled(details.guideUrl)"
                        :href="details.guideUrl"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"
                        data-testid="integration-guide"
                    >
                        {{ $t('integrations.setup_guide') }}
                        <IconExternalLink class="size-3.5" />
                    </a>
                </div>
                <IntegrationSteps
                    :steps="details.steps"
                    :name="integrationName(details, $t)"
                    :mcp-url="mcpUrl"
                    :open-url="details.openUrl"
                />
            </section>

            <IntegrationExamples :integration="details" />
        </div>
    </SettingsLayout>
</template>
