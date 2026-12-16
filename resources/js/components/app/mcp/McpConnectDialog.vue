<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { computed } from 'vue';

import IntegrationOpenButton from '@/components/app/integrations/IntegrationOpenButton.vue';
import McpConnectorFields from '@/components/app/mcp/McpConnectorFields.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import type { McpClient, McpConnectStep } from '@/types/app/mcp';

const props = defineProps<{
    client: McpClient;
    mcpUrl: string;
}>();

const open = defineModel<boolean>('open', { default: false });

const page = usePage();
const selfHosted = computed(() => page.props.selfHosted);

/** Claude and ChatGPT list TryPost Cloud in their directories; a self-hosted server is added by hand. */
const DIRECTORY_STEPS: McpConnectStep[] = ['open', 'login'];
const MANUAL_STEPS: McpConnectStep[] = ['add', 'login'];

const steps = computed((): McpConnectStep[] => {
    if (selfHosted.value) {
        return MANUAL_STEPS;
    }

    return DIRECTORY_STEPS;
});

const stepNumber = (position: number): number => position + 1;

const stepKey = (step: McpConnectStep): string => {
    if (step === 'add') {
        return `mcp.dialog.steps.add_${props.client.id}`;
    }

    return `mcp.dialog.steps.${step}`;
};

const openUrl = computed((): string => {
    if (selfHosted.value) {
        return props.client.connectorUrl;
    }

    return props.client.directoryUrl;
});

const focusDialogFrame = (event: Event): void => {
    event.preventDefault();
    (event.target as HTMLElement | null)?.focus({ preventScroll: true });
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            class="outline-none sm:max-w-xl"
            data-testid="mcp-dialog"
            @open-auto-focus="focusDialogFrame"
        >
            <DialogHeader class="flex-row items-start gap-4 pe-8 text-start">
                <span
                    class="inline-flex size-11 shrink-0 items-center justify-center rounded-xl border border-border bg-card"
                    aria-hidden="true"
                >
                    <component
                        :is="client.logo"
                        class="size-6 text-foreground"
                    />
                </span>
                <div class="flex min-w-0 flex-col gap-1">
                    <DialogTitle>
                        {{ $t('mcp.dialog.title', { client: client.label }) }}
                    </DialogTitle>
                    <DialogDescription>
                        {{ $t('mcp.dialog.description') }}
                    </DialogDescription>
                </div>
            </DialogHeader>

            <ol class="flex flex-col gap-2.5">
                <li
                    v-for="(step, index) in steps"
                    :key="step"
                    class="flex items-start gap-2.5 text-sm text-foreground"
                    :data-testid="`mcp-dialog-step-${step}`"
                >
                    <span
                        class="inline-flex size-5 shrink-0 items-center justify-center rounded-full bg-secondary text-xs font-semibold tabular-nums"
                        aria-hidden="true"
                    >
                        {{ stepNumber(index) }}
                    </span>
                    {{ $t(stepKey(step), { client: client.label }) }}
                </li>
            </ol>

            <div
                v-if="selfHosted"
                class="overflow-hidden rounded-xl border border-border-strong bg-card"
            >
                <div
                    class="relative flex h-8 items-center gap-1.5 border-b border-border bg-muted px-3"
                    aria-hidden="true"
                >
                    <span class="size-2.5 rounded-full bg-[#ff5f57]" />
                    <span class="size-2.5 rounded-full bg-[#febc2e]" />
                    <span class="size-2.5 rounded-full bg-[#28c840]" />
                    <span
                        class="absolute inset-x-0 flex items-center justify-center gap-1.5 text-xs font-medium text-muted-foreground"
                    >
                        <component
                            :is="client.logo"
                            aria-hidden="true"
                            class="size-3.5 text-foreground"
                        />
                        {{ client.label }}
                    </span>
                </div>
                <McpConnectorFields
                    :mcp-url="mcpUrl"
                    testid="mcp-dialog"
                    class="p-4"
                />
            </div>

            <DialogFooter>
                <p
                    class="flex items-center gap-1.5 text-sm text-muted-foreground max-sm:w-full max-sm:justify-center sm:me-auto"
                    aria-live="polite"
                    data-testid="mcp-dialog-waiting"
                >
                    <Spinner class="size-3.5 shrink-0 text-primary-text" />
                    {{ $t('mcp.dialog.waiting') }}
                </p>
                <IntegrationOpenButton
                    :name="client.label"
                    :href="openUrl"
                    data-testid="mcp-dialog-open"
                />
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
