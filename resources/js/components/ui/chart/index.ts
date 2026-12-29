import { createContext } from 'reka-ui';
import type { Ref } from 'vue';

import type { VerifiedBadge } from '@/types/app/social-account';

export {
    VisCrosshair as ChartCrosshair,
    VisTooltip as ChartTooltip,
} from '@unovis/vue';
export { default as ChartContainer } from '@/components/ui/chart/ChartContainer.vue';
export { default as ChartDateAxis } from '@/components/ui/chart/ChartDateAxis.vue';
export { default as ChartTooltipContent } from '@/components/ui/chart/ChartTooltipContent.vue';
export { default as ChartXAxis } from '@/components/ui/chart/ChartXAxis.vue';
export { useChartMargin } from '@/components/ui/chart/useChartMargin';
export { useDateAxisLabels } from '@/components/ui/chart/useDateAxisLabels';
export { componentToString, numericTick } from '@/components/ui/chart/utils';

export type ChartConfig = Record<
    string,
    {
        label: string;
        color: string;
        avatar?: {
            platform: string;
            name: string;
            src: string | null;
            verified?: VerifiedBadge | null;
        };
    }
>;

/** One labelled number under an entry of the tooltip; a tone colors a gain or a loss. */
export type ChartTooltipDetail = {
    label: string;
    value: string;
    tone?: 'up' | 'down';
};

interface ChartContext {
    id: string;
    config: Ref<ChartConfig>;
}

export const [useChart, provideChartContext] =
    createContext<ChartContext>('Chart');
