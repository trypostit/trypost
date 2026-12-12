<script setup lang="ts">
import { computed, nextTick, ref, watch } from 'vue';


import BlueskyPreview from '@/components/app/posts/previews/BlueskyPreview.vue';
import DiscordPreview from '@/components/app/posts/previews/DiscordPreview.vue';
import FacebookPreview from '@/components/app/posts/previews/FacebookPreview.vue';
import GoogleBusinessPreview from '@/components/app/posts/previews/GoogleBusinessPreview.vue';
import InstagramPreview from '@/components/app/posts/previews/InstagramPreview.vue';
import LinkedInPreview from '@/components/app/posts/previews/LinkedInPreview.vue';
import MastodonPreview from '@/components/app/posts/previews/MastodonPreview.vue';
import PinterestPreview from '@/components/app/posts/previews/PinterestPreview.vue';
import TelegramPreview from '@/components/app/posts/previews/TelegramPreview.vue';
import ThreadsPreview from '@/components/app/posts/previews/ThreadsPreview.vue';
import TikTokPreview from '@/components/app/posts/previews/TikTokPreview.vue';
import type { PreviewAccount } from '@/components/app/posts/previews/types';
import XPreview from '@/components/app/posts/previews/XPreview.vue';
import YouTubePreview from '@/components/app/posts/previews/YouTubePreview.vue';
import { useXLinkDefuser } from '@/composables/app/useXLinkDefuser';
import { getPlatformLabel } from '@/composables/usePlatformLogo';
import { mediaRuleFor } from '@/lib/app/contentTypeMediaRules';
import {
    repliesAreComments,
    threadRepliesOf,
    threadReplyContentType,
    threadUnsupportedKey,
} from '@/lib/app/threadReplies';
import { withCoversFor } from '@/lib/app/videoFrame';
import { blank, filled } from '@/lib/helpers';
import type { ContentTypeValue } from '@/types/app/content-type';
import type { MediaItem } from '@/types/app/media';
import type { ThreadReply } from '@/types/app/thread-reply';
import type { PlatformValue, PublishConfig } from '@/types/platform';

interface Props {
    platform: PlatformValue;
    socialAccount: PreviewAccount | null | undefined;
    content: string;
    media: MediaItem[];
    contentType?: ContentTypeValue;
    meta?: Record<string, any>;
    /** Local scheduled datetime (datetime-local); falls back to now in previews. */
    postedAt?: string | null;
    /** The thread post being edited: -1 is the first post, otherwise the reply index. */
    activePost?: number;
    /** The account's `publishConfig` (`Platform::publishConfig()`). */
    publishConfig?: PublishConfig | null;
    /** Whether the network's connect asks for the scope replies need; off, the preview shows none, as the server publishes none. */
    repliesEnabled?: boolean;
}

const props = withDefaults(defineProps<Props>(), { repliesEnabled: true });

const { contentFor } = useXLinkDefuser();

/**
 * X publishes links defused (`acme(.)com`), so the preview has to show that or it
 * promises text the network never receives. Every preview goes through here, which
 * keeps the rewrite in one place on the client just as it is on the server.
 */
const previewContent = computed((): string => contentFor(props.content, props.platform));

/** Whether this post's network takes a cover image, so its preview shows the one uploaded. */
const takesCoverImage = computed((): boolean => {
    if (!filled(props.contentType)) {
        return false;
    }

    return mediaRuleFor(props.contentType)?.supports_custom_video_cover ?? false;
});

const previewMedia = computed((): MediaItem[] => withCoversFor(props.media, takesCoverImage.value));

const showsThread = computed(() =>
    blank(
        threadUnsupportedKey(
            props.platform,
            props.contentType ?? null,
            props.repliesEnabled,
        ),
    ),
);

const previewMeta = computed((): Record<string, any> | undefined => {
    const meta = props.meta;

    if (showsThread.value) {
        return meta;
    }

    if (!filled(meta)) {
        return meta;
    }

    return Object.fromEntries(Object.entries(meta).filter(([key]) => key !== 'thread_replies'));
});

const shownReplies = computed((): { reply: ThreadReply; index: number }[] => {
    if (!showsThread.value) {
        return [];
    }

    if (repliesAreComments(props.platform)) {
        return [];
    }

    return threadRepliesOf(props.meta)
        .map((reply, index) => ({ reply, index }))
        .filter(({ reply }) => hasContent(reply));
});

/** A reply shows once it holds text, media or a poll. */
const hasContent = (reply: ThreadReply): boolean => {
    if (filled(reply.text) || filled(reply.media)) {
        return true;
    }

    return filled(reply.poll);
};

const threadReplies = computed((): ThreadReply[] =>
    shownReplies.value.map(({ reply }) => reply),
);

/** A reply repeats the post's content warning and carries its own poll. */
const replyMeta = (reply: ThreadReply): Record<string, any> => ({
    spoiler_text: props.meta?.spoiler_text,
    poll: reply.poll,
});

const thread = ref<HTMLElement | null>(null);

/** Keeps the post being edited in view: an empty reply has no preview, so the closest one above it stands in. */
watch(
    () => props.activePost,
    async (active) => {
        if (active === undefined || !threadReplies.value.length) {
            return;
        }

        await nextTick();
        const position = shownReplies.value.filter(
            ({ index }) => index <= active,
        ).length;
        thread.value
            ?.querySelectorAll(':scope > [data-thread-post]')
            [position]?.scrollIntoView({
            block: 'nearest',
            behavior: 'smooth',
        });
    },
);

const resolvedSocialAccount = computed((): PreviewAccount => props.socialAccount ?? {
    id: '',
    platform: props.platform,
    display_name: '',
    username: '',
    display_label: getPlatformLabel(props.platform),
    handle_label: getPlatformLabel(props.platform),
    avatar_url: null,
});

const previewComponent = computed(() => {
    switch (props.platform) {
        case 'linkedin':
        case 'linkedin-page':
            return LinkedInPreview;
        case 'x':
            return XPreview;
        case 'facebook':
            return FacebookPreview;
        case 'instagram':
        case 'instagram-facebook':
        case 'instagram-unified':
            return InstagramPreview;
        case 'threads':
            return ThreadsPreview;
        case 'tiktok':
            return TikTokPreview;
        case 'youtube':
            return YouTubePreview;
        case 'pinterest':
            return PinterestPreview;
        case 'bluesky':
            return BlueskyPreview;
        case 'mastodon':
            return MastodonPreview;
        case 'telegram':
            return TelegramPreview;
        case 'discord':
            return DiscordPreview;
        case 'google_business':
            return GoogleBusinessPreview;
        default:
            return LinkedInPreview;
    }
});
</script>

<template>
    <div
        class="overflow-hidden rounded-lg border bg-card text-card-foreground"
    >
        <div
            ref="thread"
            :data-testid="threadReplies.length ? 'preview-thread' : undefined"
        >
            <div data-thread-post>
            <component
                :is="previewComponent"
                :social-account="resolvedSocialAccount"
                :content="previewContent"
                :media="previewMedia"
                :content-type="contentType"
                :meta="previewMeta"
                :posted-at="postedAt"
                :publish-config="publishConfig"
                :thread-position="threadReplies.length ? 'first' : undefined"
            />
            </div>
            <div
                v-for="(reply, index) in threadReplies"
                :key="reply.key"
                data-thread-post
                :data-testid="`preview-thread-reply-${index}`"
            >
                <component
                    :is="previewComponent"
                    :social-account="resolvedSocialAccount"
                    :content="contentFor(reply.text, platform)"
                    :media="reply.media"
                    :content-type="threadReplyContentType(platform, reply)"
                    :meta="replyMeta(reply)"
                    :posted-at="postedAt"
                    :publish-config="publishConfig"
                    :thread-position="
                        index === threadReplies.length - 1 ? 'last' : 'middle'
                    "
                />
            </div>
        </div>
    </div>
</template>
