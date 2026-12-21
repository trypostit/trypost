<script setup lang="ts">
import { Head, router, usePage } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

import ChannelChargeDialog from '@/components/app/billing/ChannelChargeDialog.vue';
import WelcomeChoiceCard from '@/components/app/welcome/WelcomeChoiceCard.vue';
import WelcomeContinueButton from '@/components/app/welcome/WelcomeContinueButton.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import WelcomeLayout from '@/layouts/WelcomeLayout.vue';
import { filled } from '@/lib/helpers';
import {
    channelsReviewArt,
    platformArt,
    welcomeOptionArt,
} from '@/lib/welcomeOptions';
import {
    cancel as cancelRoute,
    destroy as destroyRoute,
    move as moveRoute,
} from '@/routes/app/billing/channels/review';
import type { PendingChannelCharge } from '@/types/app/plan';

type Choice = 'move' | 'remove' | 'cancel';

type Translate = (key: string, replacements?: Record<string, string>) => string;

interface ReviewedChannel {
    id: string;
    platform: string;
    display_label: string | null;
    handle_label: string | null;
    avatar_url: string | null;
}

interface ReviewedWorkspace {
    id: string;
    name: string;
    channels: ReviewedChannel[];
}

const CHOICES: Choice[] = ['move', 'remove', 'cancel'];

const props = defineProps<{
    included: number;
    channelCount: number;
    canAct: boolean;
    ownerName: string;
    workspaces: ReviewedWorkspace[];
}>();

const page = usePage();

const choice = ref<Choice | null>(null);
const selected = ref<string[]>([]);
const pendingCharge = ref<PendingChannelCharge | null>(null);
const isRemoveDialogOpen = ref(false);
const isMoving = ref(false);
const isRemoving = ref(false);

const channelsError = computed(
    (): string | undefined => page.props.errors?.channels,
);

const stillToRemove = computed(
    (): number => props.channelCount - props.included - selected.value.length,
);

const canRemove = computed((): boolean => stillToRemove.value <= 0);

const picksChannels = computed((): boolean => choice.value === 'remove');

const showsStillToRemove = computed((): boolean => {
    if (!picksChannels.value) {
        return false;
    }

    return !canRemove.value;
});

const continueDisabled = computed((): boolean => {
    if (choice.value === null) {
        return true;
    }

    if (choice.value === 'remove') {
        return !canRemove.value;
    }

    return false;
});

const replacements = computed(
    (): Record<string, string> => ({
        count: String(props.channelCount),
        included: String(props.included),
    }),
);

const memberReplacements = computed(
    (): Record<string, string> => ({ owner: props.ownerName }),
);

const stillToRemoveReplacements = computed(
    (): Record<string, string> => ({ count: String(stillToRemove.value) }),
);

const selectedReplacements = computed(
    (): Record<string, string> => ({ count: String(selected.value.length) }),
);

const choiceLabel = ($t: Translate, option: Choice): string =>
    $t(`billing.channels.review.${option}_heading`);

const choiceDescription = ($t: Translate, option: Choice): string =>
    $t(`billing.channels.review.${option}_body`, replacements.value);

const continueLabel = ($t: Translate): string => {
    if (choice.value === null) {
        return $t('welcome.continue');
    }

    return $t(`billing.channels.review.${choice.value}_button`);
};

const isSelected = (channel: ReviewedChannel): boolean =>
    selected.value.includes(channel.id);

const channelName = (channel: ReviewedChannel): string => {
    if (filled(channel.display_label)) {
        return channel.display_label;
    }

    return channel.handle_label ?? '';
};

const pick = (option: Choice): void => {
    choice.value = option;
};

const toggleChannel = (channel: ReviewedChannel): void => {
    if (isSelected(channel)) {
        selected.value = selected.value.filter((id) => id !== channel.id);

        return;
    }

    selected.value = [...selected.value, channel.id];
};

const openMove = (): void => {
    pendingCharge.value = {
        channels: props.channelCount,
        included: props.included,
        moves_plan: true,
    };
};

const closeMove = (): void => {
    pendingCharge.value = null;
};

const confirmMove = (): void => {
    router.post(
        moveRoute.url(),
        {},
        {
            onStart: () => {
                isMoving.value = true;
            },
            onFinish: () => {
                isMoving.value = false;
                pendingCharge.value = null;
            },
        },
    );
};

const openRemove = (): void => {
    isRemoveDialogOpen.value = true;
};

const closeRemove = (): void => {
    isRemoveDialogOpen.value = false;
};

const confirmRemove = (): void => {
    router.delete(destroyRoute.url(), {
        data: { channels: selected.value },
        onStart: () => {
            isRemoving.value = true;
        },
        onSuccess: () => {
            selected.value = [];
        },
        onFinish: () => {
            isRemoving.value = false;
            isRemoveDialogOpen.value = false;
        },
    });
};

const cancelSubscription = (): void => {
    window.location.assign(cancelRoute.url());
};

const proceed = (): void => {
    if (choice.value === 'move') {
        openMove();

        return;
    }

    if (choice.value === 'remove') {
        openRemove();

        return;
    }

    if (choice.value === 'cancel') {
        cancelSubscription();
    }
};
</script>

<template>
    <Head :title="$t('billing.channels.review.title')" />

    <WelcomeLayout
        :title="$t('billing.channels.review.title')"
        :description="$t('billing.channels.review.description', replacements)"
        actions-size="3xl"
        sticky-actions
    >
        <p
            v-if="!canAct"
            class="text-center text-sm text-muted-foreground"
            data-testid="channels-review-member"
        >
            {{ $t('billing.channels.review.member_body', memberReplacements) }}
        </p>

        <div v-else class="flex flex-col gap-8" data-testid="channels-review">
            <div class="flex flex-col gap-2">
                <WelcomeChoiceCard
                    v-for="option in CHOICES"
                    :key="option"
                    :label="choiceLabel($t, option)"
                    :description="choiceDescription($t, option)"
                    :art="welcomeOptionArt(channelsReviewArt, option)"
                    :selected="choice === option"
                    :testid="`channels-review-${option}`"
                    @select="pick(option)"
                />
            </div>

            <section
                v-if="picksChannels"
                class="flex flex-col gap-4"
                data-testid="channels-review-channels"
            >
                <h2 class="text-sm font-medium text-foreground">
                    {{ $t('billing.channels.review.remove_pick') }}
                </h2>

                <div
                    v-for="workspace in workspaces"
                    :key="workspace.id"
                    class="flex flex-col gap-2"
                >
                    <h3 class="text-xs font-medium text-muted-foreground">
                        {{ workspace.name }}
                    </h3>
                    <div class="grid gap-2 sm:grid-cols-2">
                        <WelcomeChoiceCard
                            v-for="channel in workspace.channels"
                            :key="channel.id"
                            multiple
                            :label="channelName(channel)"
                            :art="platformArt(channel.platform)"
                            :selected="isSelected(channel)"
                            :testid="`channels-review-channel-${channel.id}`"
                            @select="toggleChannel(channel)"
                        />
                    </div>
                </div>
            </section>
        </div>

        <template v-if="canAct" #actions>
            <div class="flex w-full flex-col items-center gap-3 sm:max-w-sm">
                <p
                    v-if="channelsError"
                    class="text-sm text-destructive"
                    data-testid="channels-review-error"
                >
                    {{ channelsError }}
                </p>
                <p
                    v-if="showsStillToRemove"
                    class="text-sm text-muted-foreground"
                    data-testid="channels-review-still-to-remove"
                >
                    {{
                        $t(
                            'billing.channels.review.remove_needed',
                            stillToRemoveReplacements,
                        )
                    }}
                </p>
                <WelcomeContinueButton
                    :label="continueLabel($t)"
                    :disabled="continueDisabled"
                    :processing="isMoving"
                    testid="channels-review-continue"
                    @continue="proceed"
                />
            </div>
        </template>

        <ChannelChargeDialog
            :charge="pendingCharge"
            :processing="isMoving"
            @confirm="confirmMove"
            @cancel="closeMove"
        />

        <Dialog v-model:open="isRemoveDialogOpen">
            <DialogContent data-testid="channels-review-remove-dialog">
                <DialogHeader>
                    <DialogTitle>
                        {{
                            $t(
                                'billing.channels.review.remove_confirm_title',
                                selectedReplacements,
                            )
                        }}
                    </DialogTitle>
                    <DialogDescription>
                        {{
                            $t(
                                'billing.channels.review.remove_confirm_description',
                            )
                        }}
                    </DialogDescription>
                </DialogHeader>
                <DialogFooter>
                    <Button
                        variant="outline"
                        data-testid="channels-review-remove-cancel"
                        @click="closeRemove"
                    >
                        {{ $t('common.cancel') }}
                    </Button>
                    <Button
                        variant="destructive"
                        :loading="isRemoving"
                        data-testid="channels-review-remove-confirm"
                        @click="confirmRemove"
                    >
                        {{
                            $t('billing.channels.review.remove_confirm_button')
                        }}
                    </Button>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    </WelcomeLayout>
</template>
