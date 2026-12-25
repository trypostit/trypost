import { useHttp } from '@inertiajs/vue3';
import { trans } from 'laravel-vue-i18n';
import { ref } from 'vue';
import { toast } from 'vue-sonner';

import { filled } from '@/lib/helpers';
import { store as moveChannelPlan } from '@/routes/app/billing/channels/move';
import type { PendingChannelCharge } from '@/types/app/plan';

export const useMoveChannelPlan = (onMoved: () => void) => {
    const pendingMove = ref<PendingChannelCharge | null>(null);
    const moveHttp = useHttp<Record<string, never>, null>({});

    const askToMove = (charge: PendingChannelCharge): void => {
        pendingMove.value = charge;
    };

    const dismissMove = (): void => {
        pendingMove.value = null;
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
        onMoved();
    };

    return { pendingMove, moveHttp, askToMove, dismissMove, confirmMove };
};
