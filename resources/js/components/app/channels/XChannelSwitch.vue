<script setup lang="ts">
import { IconExternalLink } from '@tabler/icons-vue';

import XBalanceWarning from '@/components/app/XBalanceWarning.vue';
import { Switch } from '@/components/ui/switch';
import { useXChannelSwitchBalance } from '@/composables/app/channels/useXChannelSwitchBalance';
import { useBalanceReloadOnFocus } from '@/composables/app/useBalanceReloadOnFocus';
import { BALANCE_DOCS_URL } from '@/lib/app/docs';
import type { XUnfundedProp } from '@/types/app/wallet';

const props = defineProps<{
    copyGroup: string;
    testIdPrefix: string;
    sectionTestId: string;
    switchTestId: string;
    unfundedProp: XUnfundedProp;
    canToggle: boolean;
    enabled: boolean;
    isSaving: boolean;
    unfunded: boolean;
}>();

const emit = defineEmits<{
    'update:enabled': [value: boolean];
}>();

const unfundedXWallet = useXChannelSwitchBalance(
    () => props.unfunded,
    () => props.enabled,
);

useBalanceReloadOnFocus([props.unfundedProp, 'walletStatus'], unfundedXWallet);

const copyKey = (key: string): string => `${props.copyGroup}.${key}`;

const testId = (suffix: string): string => `${props.testIdPrefix}-${suffix}`;

const toggle = (value: boolean): void => {
    emit('update:enabled', value);
};
</script>

<template>
    <section
        class="flex flex-col gap-3 md:flex-row md:items-center md:justify-between"
        :data-testid="sectionTestId"
    >
        <div class="min-w-0 md:max-w-[707px]">
            <h2 class="text-base leading-5 font-emphasis text-foreground">
                {{ $t(copyKey('title')) }}
            </h2>
            <p
                class="text-sm text-muted-foreground"
                :data-testid="testId('description')"
            >
                <slot name="description" />
                <a
                    :href="BALANCE_DOCS_URL"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="inline-flex items-center gap-1 text-primary-text underline underline-offset-2 hover:text-primary-text-hover"
                    :data-testid="testId('learn-more')"
                >
                    {{ $t('common.learn_more') }}
                    <IconExternalLink class="size-3.5" />
                </a>
            </p>
            <p
                v-if="!canToggle"
                class="mt-2 text-sm text-muted-foreground"
                :data-testid="testId('owner-only')"
            >
                {{ $t(copyKey('owner_only')) }}
            </p>
            <XBalanceWarning
                v-if="unfundedXWallet"
                :wallet="unfundedXWallet"
                :message-group="copyKey('unfunded')"
                :test-id-prefix="testId('unfunded')"
                :data-testid="testId('unfunded')"
                class="mt-2"
            />
        </div>

        <Switch
            v-if="canToggle"
            :model-value="enabled"
            :disabled="isSaving"
            :aria-label="$t(copyKey('title'))"
            :data-testid="switchTestId"
            @update:model-value="toggle"
        />
    </section>
</template>
