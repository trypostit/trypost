import {
    IconAlertTriangle,
    IconClockPause,
    IconCreditCardOff,
    IconDoorExit,
    IconPencilOff,
    IconPlugConnectedX,
    IconPlugX,
    IconTrendingDown,
    IconZzz,
} from '@tabler/icons-vue';
import type { Component } from 'vue';

import type { ChurnSignal, RiskLevel } from '@/types/admin/userInsights';

/** The day counts and "by half" repeat `ResolveLifecycleStage` and `BuildChurnRisk`: change them together. */
export const CHURN_SIGNALS: Record<ChurnSignal, { label: string; icon: Component }> = {
    cancelling: { label: 'Cancelling', icon: IconDoorExit },
    past_due: { label: 'Payment past due', icon: IconCreditCardOff },
    dormant: { label: 'No post in 21+ days', icon: IconZzz },
    posting_paused: { label: 'No post in 7+ days', icon: IconClockPause },
    never_posted: { label: 'Never posted', icon: IconPencilOff },
    no_channels: { label: 'No channel', icon: IconPlugX },
    channels_disconnected: { label: 'Channels need reconnecting', icon: IconPlugConnectedX },
    posting_dropped: { label: 'Posting dropped by half', icon: IconTrendingDown },
    posts_failing: { label: 'Posts failing', icon: IconAlertTriangle },
};

export const RISK_LEVELS: Record<RiskLevel, { label: string; dot: string }> = {
    high: { label: 'High', dot: 'bg-destructive' },
    medium: { label: 'Medium', dot: 'bg-warning' },
    low: { label: 'Low', dot: 'bg-muted-foreground' },
};
