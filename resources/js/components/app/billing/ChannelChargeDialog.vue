<script setup lang="ts">
import { useHttp } from '@inertiajs/vue3';
import { IconCheck } from '@tabler/icons-vue';
import type { CheckboxCheckedState } from 'reka-ui';
import { computed, ref, watch } from 'vue';

import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Skeleton } from '@/components/ui/skeleton';
import { tierIncludes, tierRange } from '@/lib/app/channelPriceTiers';
import { blank, filled } from '@/lib/helpers';
import { preview as previewChannelCharge } from '@/routes/app/billing/channels';
import type {
    ChannelCharge,
    ChannelPriceTier,
    PendingChannelCharge,
} from '@/types/app/plan';
import type { Translate } from '@/types/translate';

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
const acknowledged = ref(false);

const http = useHttp<Record<string, never>, ChannelCharge>({});

const open = computed((): boolean => filled(props.charge));

const chargedChannels = computed((): number => {
    if (filled(props.charge)) {
        return props.charge.channels;
    }

    return 0;
});

const loadPrice = async (): Promise<void> => {
    if (!open.value) {
        return;
    }

    price.value = null;
    loadFailed.value = false;
    acknowledged.value = false;

    try {
        price.value = await http.get(
            previewChannelCharge.url({
                query: { channels: chargedChannels.value },
            }),
        );
    } catch {
        loadFailed.value = true;
    }
};

watch(() => props.charge, loadPrice, { immediate: true });

const isLoadingPrice = computed((): boolean => {
    if (filled(price.value)) {
        return false;
    }

    return !loadFailed.value;
});

const tiers = computed((): ChannelPriceTier[] => {
    if (filled(price.value)) {
        return price.value.tiers;
    }

    return [];
});

const hasTiers = computed((): boolean => filled(tiers.value));

const canConfirm = computed((): boolean => {
    if (blank(price.value)) {
        return false;
    }

    return acknowledged.value;
});

const channelsReplacements = computed(
    (): Record<string, string> => ({
        count: String(chargedChannels.value),
    }),
);

const monthlyReplacements = computed((): Record<string, string> => {
    if (filled(price.value)) {
        return { amount: price.value.monthly };
    }

    return { amount: '' };
});

const tierPrice = ($t: Translate, tier: ChannelPriceTier): string => {
    if (tier.flat) {
        return $t('billing.channels.dialog.tier_flat', { amount: tier.price });
    }

    return $t('billing.channels.dialog.tier_each', { amount: tier.price });
};

const isCurrentTier = (tier: ChannelPriceTier): boolean =>
    tierIncludes(tier, chargedChannels.value);

const tierClass = (tier: ChannelPriceTier): string => {
    if (isCurrentTier(tier)) {
        return 'font-medium text-foreground';
    }

    return 'text-muted-foreground';
};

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

const updateAcknowledged = (value: CheckboxCheckedState): void => {
    acknowledged.value = value === true;
};
</script>

<template>
    <Dialog :open="open" @update:open="updateOpen">
        <DialogContent class="sm:max-w-lg" data-testid="channel-charge-dialog">
            <DialogHeader>
                <DialogTitle data-testid="channel-charge-title">
                    {{ $t('billing.channels.dialog.title') }}
                </DialogTitle>
                <DialogDescription data-testid="channel-charge-description">
                    {{ $t('billing.channels.dialog.description') }}
                </DialogDescription>
            </DialogHeader>

            <div
                v-if="isLoadingPrice"
                class="grid gap-3 rounded-xl border border-border p-5"
            >
                <Skeleton class="h-4 w-1/3" />
                <Skeleton class="h-8 w-1/2" />
                <Skeleton class="h-4 w-2/3" />
            </div>

            <div
                v-else-if="loadFailed"
                class="flex items-center justify-between gap-3 rounded-xl border border-border p-4 text-sm text-destructive"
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

            <div v-else class="flex flex-col gap-6">
                <div class="rounded-xl bg-muted p-5">
                    <span class="text-sm text-muted-foreground">
                        {{ $t('billing.channels.dialog.monthly_label') }}
                    </span>
                    <p
                        class="mt-1 text-3xl font-semibold tracking-tight text-foreground"
                        data-testid="channel-charge-monthly"
                    >
                        {{
                            $t(
                                'billing.channels.dialog.per_month',
                                monthlyReplacements,
                            )
                        }}
                    </p>
                    <p
                        class="mt-1 text-sm text-muted-foreground"
                        data-testid="channel-charge-monthly-detail"
                    >
                        {{
                            $tChoice(
                                'billing.channels.dialog.monthly_detail',
                                chargedChannels,
                                channelsReplacements,
                            )
                        }}
                    </p>
                    <div
                        class="mt-4 flex items-end justify-between gap-4 border-t border-border pt-4 text-sm"
                    >
                        <div class="flex flex-col">
                            <span class="font-medium text-foreground">
                                {{ $t('billing.channels.dialog.due_now_label') }}
                            </span>
                            <span class="text-muted-foreground">
                                {{ $t('billing.channels.dialog.due_now_detail') }}
                            </span>
                        </div>
                        <span
                            class="font-semibold text-foreground"
                            data-testid="channel-charge-due-now"
                        >
                            {{ price?.due_now }}
                        </span>
                    </div>
                </div>

                <div
                    v-if="hasTiers"
                    class="flex flex-col gap-1"
                    data-testid="channel-charge-tiers"
                >
                    <span class="mb-1 text-sm font-medium text-foreground">
                        {{ $t('billing.channels.dialog.tiers_title') }}
                    </span>
                    <ul class="flex flex-col text-sm">
                        <li
                            v-for="tier in tiers"
                            :key="tier.from"
                            class="flex items-center justify-between gap-4 py-1.5"
                            :class="tierClass(tier)"
                            :data-testid="`channel-charge-tier-${tier.from}`"
                        >
                            <span class="flex items-center gap-2">
                                <IconCheck
                                    v-if="isCurrentTier(tier)"
                                    class="size-4 text-primary-strong"
                                    stroke-width="2.5"
                                    data-testid="channel-charge-current-tier"
                                />
                                <span v-else class="size-4" />
                                {{ tierRange($t, tier) }}
                                <span
                                    v-if="isCurrentTier(tier)"
                                    class="sr-only"
                                >
                                    {{
                                        $t(
                                            'billing.channels.dialog.tier_current',
                                        )
                                    }}
                                </span>
                            </span>
                            <span>{{ tierPrice($t, tier) }}</span>
                        </li>
                    </ul>
                </div>

                <label
                    class="flex cursor-pointer items-start gap-3 text-sm text-foreground"
                    data-testid="channel-charge-acknowledge"
                >
                    <Checkbox
                        class="mt-0.5"
                        :model-value="acknowledged"
                        @update:model-value="updateAcknowledged"
                    />
                    <span>
                        {{
                            $t(
                                'billing.channels.dialog.acknowledge',
                                monthlyReplacements,
                            )
                        }}
                    </span>
                </label>
            </div>

            <DialogFooter>
                <Button
                    variant="outline"
                    data-testid="channel-charge-cancel"
                    @click="cancel"
                >
                    {{ $t('common.cancel') }}
                </Button>
                <Button
                    :disabled="!canConfirm"
                    :loading="processing"
                    data-testid="channel-charge-confirm"
                    @click="confirm"
                >
                    {{ $t('billing.channels.dialog.confirm') }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
