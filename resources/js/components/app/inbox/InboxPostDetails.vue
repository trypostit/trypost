<script setup lang="ts">
import { trans } from 'laravel-vue-i18n';
import { useTemplateRef, watch } from 'vue';
import { toast } from 'vue-sonner';

import { destroy as destroyPost } from '@/actions/App/Http/Controllers/App/PostController';
import PostDetailsDialog from '@/components/app/publish/PostDetailsDialog.vue';
import ConfirmDeleteModal from '@/components/ConfirmDeleteModal.vue';
import { schedulePostCard } from '@/composables/app/usePostCardActions';
import { usePostDetails } from '@/composables/app/usePostDetails';
import { userTimezone } from '@/preferences';
import type { PostCard, PostCardMenuAction } from '@/types/app/publish';

const props = defineProps<{
    postId: string;
}>();

const open = defineModel<boolean>('open', { required: true });

const emit = defineEmits<{
    loading: [isLoading: boolean];
}>();

const {
    detailsPost: post,
    detailsOpen: dialogOpen,
    openPost,
    editPost: editCard,
    runPostAction,
} = usePostDetails();
const deleteModal =
    useTemplateRef<InstanceType<typeof ConfirmDeleteModal>>('deleteModal');

const findAndOpenPost = async (): Promise<boolean> => {
    try {
        return await openPost(props.postId);
    } catch {
        return false;
    }
};

const loadPost = async (): Promise<void> => {
    emit('loading', true);

    const opened = await findAndOpenPost();
    emit('loading', false);

    if (opened) {
        return;
    }

    post.value = null;
    open.value = false;
    toast.error(trans('inbox.conversation.post_failed'));
};

watch(open, (value) => {
    if (value) {
        loadPost();
    } else {
        dialogOpen.value = false;
    }
});

watch(dialogOpen, (value) => {
    if (!value) {
        open.value = false;
    }
});

const runAction = (action: PostCardMenuAction, card: PostCard): void => {
    switch (action) {
        case 'publish_now':
            schedulePostCard(card.id, 'publish_now');
            break;
        case 'move_drafts':
            schedulePostCard(card.id, 'draft');
            break;
        case 'delete':
            deleteModal.value?.open({ url: destroyPost.url(card.id) });
            break;
        case 'duplicate':
        case 'share_link':
        case 'copy_link':
            runPostAction(action, card);
            break;
    }
};
</script>

<template>
    <div class="contents">
        <PostDetailsDialog
            v-if="post"
            v-model:open="dialogOpen"
            :post="post"
            :test-key="post.id"
            :timezone="userTimezone"
            @select="runAction"
            @edit="editCard"
        />
        <ConfirmDeleteModal
            v-if="post"
            ref="deleteModal"
            :title="$t('posts.edit.delete_modal.title')"
            :description="$t('posts.edit.delete_modal.description')"
            :action="$t('posts.edit.delete_modal.action')"
            :cancel="$t('posts.edit.delete_modal.cancel')"
        />
    </div>
</template>
