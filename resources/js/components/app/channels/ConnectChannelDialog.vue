<script setup lang="ts">
import { router, useHttp, usePage } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { computed, ref, watch } from 'vue';
import { toast } from 'vue-sonner';

import ChannelChargeDialog from '@/components/app/billing/ChannelChargeDialog.vue';
import ConnectChannelFlow from '@/components/app/channels/ConnectChannelFlow.vue';
import PostingGoalFlow from '@/components/app/channels/PostingGoalFlow.vue';
import {
    AlertDialog,
    AlertDialogCancel,
    AlertDialogContent,
    AlertDialogDescription,
    AlertDialogFooter,
    AlertDialogHeader,
    AlertDialogTitle,
} from '@/components/ui/alert-dialog';
import { Button } from '@/components/ui/button';
import { Dialog, DialogScrollContent } from '@/components/ui/dialog';
import {
    useConnectChannelDialog,
    type ConnectChannelState,
    type ConnectChannelStep,
} from '@/composables/app/useConnectChannelDialog';
import { getPlatformLabel } from '@/composables/usePlatformLogo';
import { filled } from '@/lib/helpers';
import { store as moveChannelPlan } from '@/routes/app/billing/channels/move';
import { settings as channelSettings } from '@/routes/app/channels';
import { store as checkChannelConnect } from '@/routes/app/channels/connect-check';
import type { ChannelConnectCheck, PendingChannelCharge } from '@/types/app/plan';
import type { AvailablePlatform } from '@/types/app/social-account';
import { Platform } from '@/types/platform';

const IN_PROGRESS_NETWORKS: Partial<Record<ConnectChannelStep, string>> = {
    instagram: Platform.Instagram,
    'instagram-facebook': Platform.Instagram,
    telegram: Platform.Telegram,
};

const page = usePage();
const platforms = computed<AvailablePlatform[]>(
    () => (page.props.connectablePlatforms as AvailablePlatform[]) ?? [],
);

const { state, close, openGoal, awaitingCheck, passCheck, dropCheck } =
    useConnectChannelDialog();

const checkHttp = useHttp<Record<string, never>, ChannelConnectCheck>({});
const moveHttp = useHttp<Record<string, never>, null>({});

const pendingMove = ref<PendingChannelCharge | null>(null);

const askToMovePlan = (check: ChannelConnectCheck): void => {
    if (!check.can_move) {
        dropCheck();
        toast.error(
            trans('billing.channels.errors.owner_must_move', {
                owner: check.owner_name,
            }),
        );

        return;
    }

    pendingMove.value = { channels: check.channels, included: check.included };
};

const checkBeforeConnecting = async (
    next: ConnectChannelState | null,
): Promise<void> => {
    if (!next) {
        return;
    }

    const check = await checkHttp
        .post(checkChannelConnect.url())
        .catch(() => null);

    if (check?.allowed === false) {
        askToMovePlan(check);

        return;
    }

    passCheck();
};

watch(awaitingCheck, checkBeforeConnecting);

const cancelMove = (): void => {
    pendingMove.value = null;
    dropCheck();
};

const moveRefusal = (): string => {
    const message = moveHttp.errors.channels;

    if (filled(message)) {
        return message;
    }

    return trans('billing.channels.errors.move_failed');
};

const confirmMove = async (): Promise<void> => {
    try {
        await moveHttp.post(moveChannelPlan.url());
    } catch {
        toast.error(moveRefusal());

        return;
    }

    if (moveHttp.hasErrors) {
        toast.error(moveRefusal());

        return;
    }

    pendingMove.value = null;
    passCheck();
};

const confirmingExit = ref(false);

const inProgressNetwork = computed(() =>
    state.value?.flow === 'connect'
        ? IN_PROGRESS_NETWORKS[state.value.step]
        : undefined,
);

const networkName = ref('');

const requestClose = (isOpen: boolean): void => {
    if (isOpen) return;

    if (inProgressNetwork.value) {
        networkName.value = getPlatformLabel(inProgressNetwork.value);
        confirmingExit.value = true;
        return;
    }

    close();
};

const exitConnection = (): void => {
    confirmingExit.value = false;
    close();
};

const focusDialogFrame = (event: Event): void => {
    event.preventDefault();
    (event.target as HTMLElement | null)?.focus({ preventScroll: true });
};

interface ConnectResult {
    accountId: string | null;
    created: boolean;
}

const openGoalForNewChannel = (result: ConnectResult | undefined): void => {
    if (result?.created && result.accountId) {
        openGoal(result.accountId);
    }
};

const handleConnected = (result: ConnectResult): void => {
    router.reload();
    openGoalForNewChannel(result);
};

const handleFlowConnected = (result: ConnectResult): void => {
    handleConnected(result);

    if (state.value?.flow !== 'goal') {
        close();
    }
};

const connectedChannel = computed(
    () =>
        (page.flash as { connectedChannel?: ConnectResult } | undefined)
            ?.connectedChannel,
);

watch(connectedChannel, openGoalForNewChannel, { immediate: true });

const customize = (accountId: string): void => {
    close();
    router.visit(channelSettings.url(accountId));
};
</script>

<template>
    <div class="contents">
    <Dialog
        :open="state !== null"
        @update:open="requestClose"
    >
        <DialogScrollContent
            v-if="state"
            :key="state.id"
            :aria-describedby="undefined"
            @open-auto-focus="focusDialogFrame"
            :class="
                state.flow === 'goal'
                    ? 'gap-0 overflow-hidden p-0 outline-none sm:max-w-[800px]'
                    : [
                          'flex flex-col gap-0 overflow-hidden px-0 pt-4 outline-none pb-0 max-sm:my-0 max-sm:h-dvh max-sm:max-w-full max-sm:rounded-none sm:my-6 sm:h-[min(700px,calc(100dvh-48px))] sm:max-w-[840px] sm:rounded-xl',
                          state.step === 'grid' || state.step === 'details'
                              ? 'bg-muted pt-0 sm:border-8 sm:border-card sm:bg-card dark:sm:border-8 dark:sm:border-background dark:sm:bg-background'
                              : '',
                      ]
            "
            data-testid="connect-channel-dialog"
        >
            <PostingGoalFlow
                v-if="state.flow === 'goal' && state.goalAccountId"
                :account-id="state.goalAccountId"
                @done="close"
                @customize="customize(state.goalAccountId)"
            />
            <ConnectChannelFlow
                v-else
                :state="state"
                :platforms="platforms"
                @close="close"
                @connected="handleFlowConnected"
            />
            <AlertDialog v-model:open="confirmingExit">
                <AlertDialogContent
                    class="gap-0 px-0 pt-6 pb-0 sm:max-w-[512px]"
                    data-testid="connect-channel-exit-confirm"
                >
                    <AlertDialogHeader class="gap-3 px-6 pb-4 text-left">
                        <AlertDialogTitle class="font-sans text-base font-medium">
                            {{ $t('channels.dialog.exit_confirm.title', { network: networkName }) }}
                        </AlertDialogTitle>
                        <AlertDialogDescription class="text-sm text-foreground">
                            {{
                                $t('channels.dialog.exit_confirm.description', {
                                    network: networkName,
                                })
                            }}
                        </AlertDialogDescription>
                    </AlertDialogHeader>
                    <AlertDialogFooter
                        class="mx-2 mb-2"
                    >
                        <AlertDialogCancel
                            data-testid="connect-channel-exit-continue"
                        >
                            {{ $t('channels.dialog.exit_confirm.continue') }}
                        </AlertDialogCancel>
                        <Button
                            variant="destructive"
                            size="lg"
                            data-testid="connect-channel-exit-leave"
                            @click="exitConnection"
                        >
                            {{ $t('channels.dialog.exit_confirm.exit') }}
                        </Button>
                    </AlertDialogFooter>
                </AlertDialogContent>
            </AlertDialog>
        </DialogScrollContent>
    </Dialog>

    <ChannelChargeDialog
        :charge="pendingMove"
        :processing="moveHttp.processing"
        @confirm="confirmMove"
        @cancel="cancelMove"
    />
    </div>
</template>
