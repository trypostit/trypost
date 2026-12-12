<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { IconSend } from '@tabler/icons-vue';
import { ref } from 'vue';

import { store } from '@/actions/App/Http/Controllers/App/PostPublishAgainController';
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

const isPublishing = ref(false);

const publishAgain = (): void => {
    router.post(
        store.url(props.post.id),
        {},
        {
            ...reload(),
            preserveScroll: true,
            onStart: () => {
                isPublishing.value = true;
            },
            onFinish: () => {
                isPublishing.value = false;
            },
            onError: toastFirstError,
        },
    );
};
</script>

<template>
    <Button
        v-if="post.can_publish_again"
        variant="outline"
        :loading="isPublishing"
        :data-testid="`post-publish-again-${testKey}`"
        @click="publishAgain"
    >
        <IconSend class="size-4" />
        {{ $t('posts.actions.publish_again') }}
    </Button>
</template>
