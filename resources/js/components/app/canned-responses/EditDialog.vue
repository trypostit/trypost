<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { watch } from 'vue';

import CannedResponseForm from '@/components/app/canned-responses/CannedResponseForm.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { update as cannedResponsesUpdate } from '@/routes/app/inbox/canned-responses';
import type { CannedResponse } from '@/types/app/canned-response';

const props = defineProps<{ cannedResponse: CannedResponse }>();
const open = defineModel<boolean>('open', { default: false });

const form = useForm({ name: '', content: '' });

watch(
    open,
    (isOpen) => {
        if (!isOpen) {
            return;
        }

        form.name = props.cannedResponse.name;
        form.content = props.cannedResponse.content;
        form.clearErrors();
    },
    { immediate: true },
);

const closeDialog = (): void => {
    open.value = false;
};

const submit = (): void => {
    form.put(cannedResponsesUpdate.url(props.cannedResponse.id), {
        preserveScroll: true,
        onSuccess: closeDialog,
    });
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            data-testid="edit-canned-response-dialog"
            class="sm:max-w-lg"
        >
            <DialogHeader>
                <DialogTitle>{{
                    $t('canned_responses.edit.title')
                }}</DialogTitle>
                <DialogDescription>
                    {{ $t('canned_responses.edit.description') }}
                </DialogDescription>
            </DialogHeader>
            <CannedResponseForm
                v-model:name="form.name"
                v-model:content="form.content"
                mode="edit"
                id-prefix="canned-response"
                :initial-name="cannedResponse.name"
                :initial-content="cannedResponse.content"
                :errors="form.errors"
                :processing="form.processing"
                @submit="submit"
                @cancel="closeDialog"
            />
        </DialogContent>
    </Dialog>
</template>
