import { useActiveUrl } from '@/composables/useActiveUrl';
import {
    board,
    calendar,
    grid,
    inbox,
    insights,
    publish,
    settings,
} from '@/routes/app/channels';

const CHANNEL_PAGES = [board, calendar, grid, inbox, insights, publish, settings];

export const useActiveChannel = () => {
    const { urlIsActive } = useActiveUrl();

    const isActiveChannel = (channelId: string): boolean =>
        CHANNEL_PAGES.some((page) => urlIsActive(page.url({ account: channelId })));

    return { isActiveChannel };
};
