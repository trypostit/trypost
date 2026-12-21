<script setup lang="ts">
import { useHttp } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';

import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Skeleton } from '@/components/ui/skeleton';
import { filled } from '@/lib/helpers';
import { preview as previewChannelCharge } from '@/routes/app/billing/channels';
import type { ChannelCharge, PendingChannelCharge } from '@/types/app/plan';

const props = defineProps<{
    charge: PendingChannelCharge | null;
    processing: boolean;
}>();

const emit = defineEmits<{
    confirm: [];
    cancel: [];
}>();

const price = ref<ChannelCharge | null>(null);
const loadFailed = ref(false);

const http = useHttp<Record<string, never>, ChannelCharge>({});

const open = computed((): boolean => filled(props.charge));

const loadPrice = async (): Promise<void> => {
    if (!props.charge) {
        return;
    }

    price.value = null;
    loadFailed.value = false;

    try {
        price.value = await http.get(
            previewChannelCharge.url({
                query: { channels: props.charge.channels },
            }),
        );
    } catch {
        loadFailed.value = true;
    }
};

watch(() => props.charge, loadPrice, { immediate: true });

const copyKey = (suffix: string): string => {
    if (props.charge?.moves_plan) {
        return `billing.channels.dialog.move_${suffix}`;
    }

    return `billing.channels.dialog.add_${suffix}`;
};

const titleKey = computed((): string => copyKey('title'));
const descriptionKey = computed((): string => copyKey('description'));
const confirmKey = computed((): string => copyKey('confirm'));

const isLoadingPrice = computed(
    (): boolean => !price.value && !loadFailed.value,
);

const descriptionReplacements = computed(
    (): Record<string, string> => ({
        included: String(props.charge?.included ?? ''),
        count: String(props.charge?.channels ?? ''),
        monthly: price.value?.monthly ?? '',
    }),
);

const dueNowReplacements = computed(
    (): Record<string, string> => ({ amount: price.value?.due_now ?? '' }),
);

const confirm = (): void => {
    emit('confirm');
};

const updateOpen = (isOpen: boolean): void => {
    if (isOpen) {
        return;
    }

    emit('cancel');
};

const cancel = (): void => {
    emit('cancel');
};
</script>

<template>
    <Dialog :open="open" @update:open="updateOpen">
        <DialogContent data-testid="channel-charge-dialog">
            <DialogHeader>
                <DialogTitle data-testid="channel-charge-title">{{
                    $t(titleKey)
                }}</DialogTitle>
                <DialogDescription
                    v-if="price"
                    data-testid="channel-charge-description"
                >
                    {{ $t(descriptionKey, descriptionReplacements) }}
                </DialogDescription>
            </DialogHeader>

            <div v-if="isLoadingPrice" class="grid gap-2">
                <Skeleton class="h-4 w-full" />
                <Skeleton class="h-4 w-2/3" />
            </div>

            <div
                v-else-if="loadFailed"
                class="flex items-center justify-between gap-3 text-sm text-destructive"
                data-testid="channel-charge-load-failed"
            >
                <span>{{ $t('billing.channels.dialog.load_failed') }}</span>
                <Button
                    variant="outline"
                    size="sm"
                    data-testid="channel-charge-retry"
                    @click="loadPrice"
                >
                    {{ $t('billing.channels.dialog.retry') }}
                </Button>
            </div>

            <p
                v-else
                class="text-sm font-emphasis text-foreground"
                data-testid="channel-charge-due-now"
            >
                {{ $t('billing.channels.dialog.due_now', dueNowReplacements) }}
            </p>

            <DialogFooter>
                <Button
                    variant="outline"
                    data-testid="channel-charge-cancel"
                    @click="cancel"
                >
                    {{ $t('common.cancel') }}
                </Button>
                <Button
                    :disabled="!price"
                    :loading="processing"
                    data-testid="channel-charge-confirm"
                    @click="confirm"
                >
                    {{ $t(confirmKey) }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
