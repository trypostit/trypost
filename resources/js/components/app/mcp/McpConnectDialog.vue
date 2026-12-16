<script setup lang="ts">
import { usePage } from '@inertiajs/vue3';
import { IconArrowUpRight } from '@tabler/icons-vue';
import { computed } from 'vue';

import McpCopyField from '@/components/app/mcp/McpCopyField.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Spinner } from '@/components/ui/spinner';
import type { McpClient } from '@/types/app/mcp';

const props = defineProps<{
    client: McpClient;
    mcpUrl: string;
}>();

const open = defineModel<boolean>('open', { default: false });

const page = usePage();

/** Claude and ChatGPT list TryPost Cloud in their directories; a self-hosted server is added by hand. */
const DIRECTORY_STEPS = ['open', 'login'];
const MANUAL_STEPS = ['add', 'login'];

const steps = computed((): string[] => {
    if (page.props.selfHosted) {
        return MANUAL_STEPS;
    }

    return DIRECTORY_STEPS;
});

const stepKey = (step: string): string => {
    if (step === 'add') {
        return `integrations.steps.manual_${props.client.id}.description`;
    }

    return `mcp.dialog.steps.${step}`;
};

const openUrl = computed((): string => {
    if (page.props.selfHosted) {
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
                        {{ index + 1 }}
                    </span>
                    {{ $t(stepKey(step), { client: client.label }) }}
                </li>
            </ol>

            <div
                v-if="page.props.selfHosted"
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
                <div class="flex flex-col gap-3 p-4">
                    <McpCopyField
                        :label="$t('mcp.name_label')"
                        :value="$t('mcp.connector_name')"
                        testid="mcp-dialog-name"
                    />
                    <McpCopyField
                        :label="$t('mcp.url_label')"
                        :value="mcpUrl"
                        testid="mcp-dialog-url"
                        ltr
                    />
                </div>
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
                <Button
                    as="a"
                    :href="openUrl"
                    target="_blank"
                    rel="noopener noreferrer"
                    data-testid="mcp-dialog-open"
                >
                    {{ $t('mcp.dialog.open', { client: client.label }) }}
                    <IconArrowUpRight class="size-4 rtl:-scale-x-100" />
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
