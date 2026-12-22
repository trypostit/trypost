<script setup lang="ts">
import IntegrationStepAction from '@/components/app/integrations/IntegrationStepAction.vue';
import type { IntegrationStep } from '@/types/app/integration';

defineProps<{
    steps: IntegrationStep[];
    name: string;
    mcpUrl: string;
    openUrl?: string;
}>();

const stepNumber = (position: number): number => position + 1;
</script>

<template>
    <ol class="rounded-xl border border-border bg-card p-5">
        <li
            v-for="(step, position) in steps"
            :key="step.key"
            class="group/step flex gap-3"
            :data-testid="`integration-step-${step.key}`"
        >
            <div class="flex flex-col items-center" aria-hidden="true">
                <span
                    class="inline-flex size-6 shrink-0 items-center justify-center rounded-full bg-primary-subtle text-xs font-semibold text-primary-text tabular-nums"
                >
                    {{ stepNumber(position) }}
                </span>
                <span
                    class="my-1.5 w-px flex-1 bg-border group-last/step:hidden"
                />
            </div>
            <div
                class="flex min-w-0 flex-1 flex-col gap-3 pb-6 group-last/step:pb-0"
            >
                <div class="flex flex-col gap-0.5 text-sm">
                    <h3 class="leading-6 font-medium text-foreground">
                        {{ $t(`integrations.steps.${step.key}.title`, { name }) }}
                    </h3>
                    <p class="text-muted-foreground">
                        {{
                            $t(`integrations.steps.${step.key}.description`, {
                                name,
                            })
                        }}
                    </p>
                </div>
                <IntegrationStepAction
                    v-for="action in step.actions"
                    :key="action"
                    :action="action"
                    :name="name"
                    :mcp-url="mcpUrl"
                    :open-url="openUrl"
                />
            </div>
        </li>
    </ol>
</template>
