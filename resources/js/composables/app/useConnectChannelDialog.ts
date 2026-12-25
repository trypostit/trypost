import { readonly, shallowRef } from 'vue';

import { filled } from '@/lib/helpers';

export type ConnectChannelStep =
    | 'grid'
    | 'details'
    | 'instagram'
    | 'instagram-facebook'
    | 'telegram';

export interface ConnectChannelState {
    id: number;
    flow: 'connect' | 'goal';
    step: ConnectChannelStep;
    reconnectId?: string;
    goalAccountId?: string;
    detailsPlatform?: string;
    canGoBack: boolean;
}

let nextId = 0;

const state = shallowRef<ConnectChannelState | null>(null);

const awaitingCheck = shallowRef<ConnectChannelState | null>(null);

const open = (): void => {
    awaitingCheck.value = { id: ++nextId, flow: 'connect', step: 'grid', canGoBack: false };
};

const openAt = (
    step: Exclude<ConnectChannelStep, 'grid' | 'details'>,
    reconnectId?: string,
): void => {
    const next: ConnectChannelState = { id: ++nextId, flow: 'connect', step, reconnectId, canGoBack: false };

    if (filled(reconnectId)) {
        state.value = next;

        return;
    }

    awaitingCheck.value = next;
};

const passCheck = (): void => {
    state.value = awaitingCheck.value;
    awaitingCheck.value = null;
};

const dropCheck = (): void => {
    awaitingCheck.value = null;
};

const openGoal = (accountId: string): void => {
    state.value = {
        id: ++nextId,
        flow: 'goal',
        step: 'grid',
        goalAccountId: accountId,
        canGoBack: false,
    };
};

const goTo = (step: Exclude<ConnectChannelStep, 'grid' | 'details'>): void => {
    if (!state.value) return;
    state.value = {
        ...state.value,
        step,
        canGoBack: true,
    };
};

const showDetails = (platform: string): void => {
    if (!state.value) return;
    state.value = {
        ...state.value,
        step: 'details',
        detailsPlatform: platform,
        canGoBack: true,
    };
};

const back = (): void => {
    if (!state.value) return;

    state.value = {
        ...state.value,
        step: 'grid',
        detailsPlatform: undefined,
        canGoBack: false,
    };
};

const close = (): void => {
    state.value = null;
};

export const useConnectChannelDialog = () => ({
    state: readonly(state),
    awaitingCheck: readonly(awaitingCheck),
    passCheck,
    dropCheck,
    open,
    openAt,
    openGoal,
    goTo,
    showDetails,
    back,
    close,
});
