<script setup lang="ts">
import { IconCheck, IconCopy } from '@tabler/icons-vue';

import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import {
    Tooltip,
    TooltipContent,
    TooltipProvider,
    TooltipTrigger,
} from '@/components/ui/tooltip';

defineProps<{
    keyword: string;
    placeholder?: string;
}>();

const confirmation = defineModel<string>({ required: true });
</script>

<template>
    <div class="flex flex-col gap-2">
        <p
            class="flex flex-wrap items-center gap-1 text-sm text-muted-foreground"
        >
            <span>{{ $t('common.confirm_modal.type') }}</span>
            <code
                class="inline-flex items-center gap-1.5 rounded-md border border-border bg-muted px-1.5 py-0.5 font-mono text-xs font-medium break-all text-foreground"
            >
                {{ keyword }}
                <TooltipProvider>
                    <Tooltip>
                        <TooltipTrigger as-child>
                            <Button
                                v-slot="{ copied }"
                                :copy="keyword"
                                variant="ghost"
                                tabindex="-1"
                                class="h-auto rounded p-0 text-muted-foreground hover:bg-transparent hover:text-foreground"
                                data-testid="confirm-delete-copy-keyword"
                            >
                                <IconCheck
                                    v-if="copied"
                                    class="size-3 text-success-text"
                                    data-testid="confirm-delete-keyword-copied"
                                />
                                <IconCopy v-else class="size-3" />
                            </Button>
                        </TooltipTrigger>
                        <TooltipContent>
                            <p>
                                {{ $t('common.confirm_modal.copy_to_clipboard') }}
                            </p>
                        </TooltipContent>
                    </Tooltip>
                </TooltipProvider>
            </code>
            <span>{{ $t('common.confirm_modal.to_confirm') }}</span>
        </p>
        <Input
            v-model="confirmation"
            :placeholder="placeholder"
            :aria-label="keyword"
            autocomplete="off"
            autofocus
            data-testid="confirm-delete-input"
        />
    </div>
</template>
