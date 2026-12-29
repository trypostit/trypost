<script setup lang="ts">
import { computed } from 'vue';

import PostStatusBadge from '@/components/app/publish/PostStatusBadge.vue';
import PlatformLogo from '@/components/PlatformLogo.vue';
import {
    Popover,
    PopoverContent,
    PopoverTrigger,
} from '@/components/ui/popover';
import { getPlatformLabel } from '@/composables/usePlatformLogo';
import date from '@/date';
import { filled } from '@/lib/helpers';
import { PublishStatus } from '@/types/app/post';
import type { PostCard } from '@/types/app/publish';
import type { ErrorCategory } from '@/types/error-category';

const props = defineProps<{
    post: PostCard;
    testKey: string;
    attemptedAt: string | null;
    timezone: string;
}>();

const CATEGORIES: ErrorCategory[] = [
    'media_format',
    'rate_limit',
    'permission',
    'content_policy',
    'server_error',
    'platform_unavailable',
    'timeout',
    'token_expired',
    'job_failed',
    'refused',
    'daily_limit',
    'channel_over_plan',
];

const CATEGORIES_WITHOUT_NETWORK_DETAILS: ErrorCategory[] = [
    'daily_limit',
    'channel_over_plan',
];

const failureCategory = (post: PostCard): ErrorCategory => {
    const category = post.failure?.category;

    if (filled(category)) {
        return category;
    }

    return 'unknown';
};

const failureReasonKey = (category: ErrorCategory): string => {
    if (CATEGORIES.includes(category)) {
        return `posts.publish.failure.categories.${category}`;
    }

    return 'posts.publish.failure.generic';
};

const isFromNetwork = (category: ErrorCategory): boolean => {
    if (CATEGORIES_WITHOUT_NETWORK_DETAILS.includes(category)) {
        return false;
    }

    return true;
};

const failure = computed(() => {
    const post = props.post;

    if (
        !post.platform ||
        (post.publish_status !== PublishStatus.Failed &&
            post.publish_status !== PublishStatus.Rejected)
    ) {
        return null;
    }

    const category = failureCategory(post);
    const at = post.failure?.failed_at ?? props.attemptedAt;

    return {
        platform: post.platform,
        account: post.social_account?.display_label ?? null,
        reasonKey: failureReasonKey(category),
        fromNetwork: isFromNetwork(category),
        details: post.error_message?.trim() || null,
        at: at ? date.formatDateTimeInTimezone(at, props.timezone) : null,
    };
});
</script>

<template>
    <Popover>
        <PopoverTrigger as-child>
            <button
                type="button"
                class="rounded-full focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring"
                :aria-label="$t('posts.publish.failure.title')"
                :data-testid="`post-status-${testKey}`"
            >
                <PostStatusBadge :status="post.status" class="cursor-pointer" />
            </button>
        </PopoverTrigger>
        <PopoverContent
            align="start"
            class="flex w-80 flex-col gap-4"
            :data-testid="`post-failure-${testKey}`"
        >
            <p class="text-sm font-emphasis text-foreground">
                {{ $t('posts.publish.failure.title') }}
            </p>
            <p
                v-if="!failure"
                class="text-sm text-foreground"
                :data-testid="`post-failure-reason-${testKey}`"
            >
                {{ $t('posts.publish.failure.generic') }}
            </p>
            <div v-else class="flex flex-col gap-2">
                <p
                    class="flex min-w-0 items-center gap-1.5 text-xs text-muted-foreground"
                >
                    <PlatformLogo :size="18" :title="null" :platform="failure.platform" />
                    <span class="truncate">
                        {{ failure.account ?? getPlatformLabel(failure.platform) }}
                    </span>
                    <template v-if="failure.at">
                        <span aria-hidden="true">·</span>
                        <time class="shrink-0">{{ failure.at }}</time>
                    </template>
                </p>
                <p
                    class="text-sm text-foreground"
                    :data-testid="`post-failure-reason-${testKey}`"
                >
                    {{ $t(failure.reasonKey) }}
                </p>
                <div v-if="failure.details" class="flex flex-col gap-1">
                    <p
                        v-if="failure.fromNetwork"
                        class="text-xs text-muted-foreground"
                        :data-testid="`post-failure-details-label-${testKey}`"
                    >
                        {{ $t('posts.publish.failure.details') }}
                    </p>
                    <p
                        class="rounded-md bg-secondary px-3 py-2 text-xs break-words text-foreground"
                        :data-testid="`post-failure-details-${testKey}`"
                    >
                        {{ failure.details }}
                    </p>
                </div>
            </div>
        </PopoverContent>
    </Popover>
</template>
