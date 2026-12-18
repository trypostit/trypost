import { filled } from '@/lib/helpers';
import type { ChannelTikTokCreatorInfo } from '@/types/app/channel';
import { TikTokPrivacyLevel } from '@/types/app/tiktok-privacy';

export const tiktokDefaultMeta = (
    creatorInfo: ChannelTikTokCreatorInfo | null | undefined,
): Record<string, unknown> => {
    if (!filled(creatorInfo)) {
        return {};
    }

    const allowComments = !creatorInfo.comment_disabled;

    if (creatorInfo.privacy_level_options.includes(TikTokPrivacyLevel.PublicToEveryone)) {
        return { privacy_level: TikTokPrivacyLevel.PublicToEveryone, allow_comments: allowComments };
    }

    return { privacy_level: null, allow_comments: allowComments };
};
