import { filled } from '@/lib/helpers';
import type { ChannelTikTokCreatorInfo } from '@/types/app/channel';
import { TikTokPrivacyLevel } from '@/types/app/tiktok-privacy';

export const tiktokDefaultMeta = (
    creatorInfo: ChannelTikTokCreatorInfo | null | undefined,
): Record<string, unknown> => {
    if (!filled(creatorInfo)) {
        return {};
    }

    const meta: Record<string, unknown> = {
        allow_comments: !creatorInfo.comment_disabled,
    };

    if (creatorInfo.privacy_level_options.includes(TikTokPrivacyLevel.PublicToEveryone)) {
        meta.privacy_level = TikTokPrivacyLevel.PublicToEveryone;
    }

    return meta;
};
