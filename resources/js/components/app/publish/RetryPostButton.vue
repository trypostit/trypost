<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { IconRefresh } from '@tabler/icons-vue';
import { ref } from 'vue';

import { store } from '@/actions/App/Http/Controllers/App/PostRetryController';
import { Button } from '@/components/ui/button';
import {
    POST_CARD_APPROVAL_RELOAD,
    toastFirstError,
    usePostCardReload,
} from '@/composables/app/usePostCardActions';
import type { PostCard } from '@/types/app/publish';

const props = defineProps<{
    post: PostCard;
    testKey: string;
}>();

const reload = usePostCardReload(POST_CARD_APPROVAL_RELOAD);

const isRetrying = ref(false);

const retry = (): void => {
    router.post(
        store.url(props.post.id),
        {},
        {
            ...reload(),
            preserveScroll: true,
            onStart: () => {
                isRetrying.value = true;
            },
            onFinish: () => {
                isRetrying.value = false;
            },
            onError: toastFirstError,
        },
    );
};
</script>

<template>
    <Button
        v-if="post.can_retry"
        variant="outline"
        :loading="isRetrying"
        :data-testid="`post-retry-${testKey}`"
        @click="retry"
    >
        <IconRefresh class="size-4" />
        {{ $t('posts.actions.retry') }}
    </Button>
</template>
