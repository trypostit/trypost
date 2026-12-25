<script setup lang="ts">
import {
    IconBookmark,
    IconBrandInstagram,
    IconDots,
    IconDotsVertical,
    IconFlask,
    IconHeart,
    IconMessageCircle,
    IconMusic,
    IconRepeat,
    IconSend,
} from '@tabler/icons-vue';
import { computed } from 'vue';

import CarouselDots from '@/components/app/posts/previews/CarouselDots.vue';
import InstagramPreviewComment from '@/components/app/posts/previews/InstagramPreviewComment.vue';
import PostMediaPreview from '@/components/app/posts/previews/PostMediaPreview.vue';
import PreviewAvatar from '@/components/app/posts/previews/PreviewAvatar.vue';
import PreviewStoryHeader from '@/components/app/posts/previews/PreviewStoryHeader.vue';
import PreviewText from '@/components/app/posts/previews/PreviewText.vue';
import PreviewVerticalCard from '@/components/app/posts/previews/PreviewVerticalCard.vue';
import type { PreviewProps } from '@/components/app/posts/previews/types';
import {
    providePreviewSoundtrack,
    soundtrackLabel,
} from '@/composables/app/composer/useReelSoundtrack';
import { usePreviewCarousel } from '@/composables/app/posts/usePreviewCarousel';
import { plainText } from '@/lib/app/plainText';
import { truncatePreviewText } from '@/lib/app/previewText';
import { threadRepliesOf } from '@/lib/app/threadReplies';
import { filled, transform } from '@/lib/helpers';
import { ContentType } from '@/types/app/content-type';
import type { InstagramAudio } from '@/types/app/instagram';

const props = defineProps<PreviewProps>();
const firstComment = computed((): string => {
    const [comment] = threadRepliesOf(props.meta);

    return transform(comment, ({ text }) => plainText(text), '');
});

const feedAspectPadding = computed((): number => {
    const meta = props.media[0]?.meta;

    if (!filled(meta)) {
        return 100;
    }

    const { width = 0, height = 0 } = meta;

    if (width <= 0) {
        return 100;
    }

    if (height <= 0) {
        return 100;
    }

    return (height / width) * 100;
});

const selectedAudio = computed((): InstagramAudio | null => {
    const audio = props.meta?.audio as InstagramAudio | null | undefined;

    if (filled(audio)) {
        return audio;
    }

    return null;
});

const audioLabel = computed(() => soundtrackLabel(selectedAudio.value));

const isTrialReel = computed(() => Boolean(props.meta?.trial_graduation));

providePreviewSoundtrack(() => selectedAudio.value);

const CAPTION_LIMIT = 100;

const caption = computed((): string => truncatePreviewText(props.content, CAPTION_LIMIT));

const { currentSlide, isCarousel } = usePreviewCarousel(() => props.media);
</script>

<template>
    <PreviewVerticalCard
        v-if="contentType === ContentType.InstagramReel"
        data-testid="instagram-reel-preview"
        :media="media"
        :actions="[
            { icon: IconHeart },
            { icon: IconMessageCircle },
            { icon: IconRepeat },
            { icon: IconSend },
            { icon: IconDots },
        ]"
    >
        <template #top>
            <span
                v-if="isTrialReel"
                class="absolute top-3 left-3 inline-flex items-center gap-1 rounded-md bg-black/50 px-2 py-1 text-xs font-medium"
                data-testid="instagram-preview-trial"
            >
                <IconFlask class="size-3.5" />
                {{ $t('posts.form.instagram.trial_reel.badge') }}
            </span>
        </template>
        <template #footer>
            <div
                class="flex items-center gap-2 font-semibold"
                data-testid="instagram-preview-username"
            >
                <PreviewAvatar
                    :account="socialAccount"
                    class="size-8 text-xs"
                />
                <span class="truncate">{{ socialAccount.handle_label }}</span>
            </div>
            <p v-if="content" class="truncate">{{ content }}</p>
            <p
                v-if="audioLabel"
                class="flex items-center gap-1 truncate text-xs"
                data-testid="instagram-preview-audio"
            >
                <IconMusic class="size-3.5 shrink-0" />
                <span class="truncate">{{ audioLabel }}</span>
            </p>
            <InstagramPreviewComment
                v-if="filled(firstComment)"
                :author="socialAccount.handle_label"
                :text="firstComment"
            />
        </template>
        <template #corner>
            <PreviewAvatar
                :account="socialAccount"
                square
                class="size-6 text-[10px] ring-2 ring-white"
            />
        </template>
    </PreviewVerticalCard>
    <PreviewVerticalCard
        v-else-if="contentType === ContentType.InstagramStory"
        data-testid="instagram-story-preview"
        :media="media"
    >
        <template #top>
            <PreviewStoryHeader
                :account="socialAccount"
                :name="socialAccount.handle_label"
            />
        </template>
        <template #footer>
            <div class="flex items-center gap-3">
                <span class="h-10 flex-1 rounded-full border border-white/70" />
                <IconHeart class="size-6" stroke-width="1.75" />
                <IconSend class="size-6" stroke-width="1.75" />
            </div>
        </template>
    </PreviewVerticalCard>
    <article
        v-else
        data-testid="instagram-preview"
        class="text-[13px] leading-[18px]"
    >
        <div
            class="flex items-center gap-2.5 px-3 py-2.5 font-semibold"
            data-testid="instagram-preview-username"
        >
            <PreviewAvatar
                :account="socialAccount"
                square
                class="size-8 text-xs"
            />
            <span class="min-w-0 flex-1 truncate">{{
                socialAccount.handle_label
            }}</span>
            <IconDotsVertical class="size-[18px]" />
        </div>
        <div
            class="relative w-full bg-muted"
            :style="{ paddingBottom: `${feedAspectPadding}%` }"
            data-testid="instagram-feed-media"
        >
            <div class="absolute inset-0">
                <PostMediaPreview
                    v-model:index="currentSlide"
                    :media="media"
                    :placeholder-icon="IconBrandInstagram"
                    :show-arrows="isCarousel"
                    :show-dots="false"
                    placeholder-class="flex size-full items-center justify-center bg-muted"
                />
            </div>
        </div>
        <CarouselDots
            v-if="isCarousel"
            class="pt-3"
            :media="media"
            :active="currentSlide"
            active-class="bg-info"
            inactive-class="bg-border-strong"
            data-testid="instagram-preview-dots"
        />
        <div class="flex items-center gap-3.5 px-3 pt-3">
            <IconHeart class="size-[22px]" stroke-width="1.75" />
            <IconMessageCircle class="size-[22px]" stroke-width="1.75" />
            <IconRepeat class="size-[22px]" stroke-width="1.75" />
            <IconSend class="size-[22px]" stroke-width="1.75" />
            <IconBookmark class="ml-auto size-[22px]" stroke-width="1.75" />
        </div>
        <div class="px-3 pt-2 pb-3">
            <p v-if="content">
                <span class="mr-1 font-semibold">{{
                    socialAccount.handle_label
                }}</span>
                <PreviewText :text="caption" :links="false" /><template
                    v-if="caption !== content"
                    >…
                    <span class="text-muted-foreground">{{
                        $t('posts.composer.preview.more')
                    }}</span></template
                >
            </p>
            <InstagramPreviewComment
                v-if="filled(firstComment)"
                :author="socialAccount.handle_label"
                :text="firstComment"
            />
        </div>
    </article>
</template>
