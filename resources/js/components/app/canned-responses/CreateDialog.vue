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
import { store as cannedResponsesStore } from '@/routes/app/inbox/canned-responses';

const open = defineModel<boolean>('open', { default: false });

const form = useForm({ name: '', content: '' });

watch(
    open,
    (isOpen) => {
        if (!isOpen) {
            return;
        }

        form.reset();
        form.clearErrors();
    },
    { immediate: true },
);

const closeDialog = (): void => {
    open.value = false;
};

const submit = (): void => {
    form.post(cannedResponsesStore.url(), {
        preserveScroll: true,
        onSuccess: closeDialog,
    });
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent
            data-testid="create-canned-response-dialog"
            class="sm:max-w-lg"
        >
            <DialogHeader>
                <DialogTitle>{{
                    $t('canned_responses.create.title')
                }}</DialogTitle>
                <DialogDescription>
                    {{ $t('canned_responses.create.description') }}
                </DialogDescription>
            </DialogHeader>
            <CannedResponseForm
                v-model:name="form.name"
                v-model:content="form.content"
                mode="create"
                id-prefix="canned-response"
                :errors="form.errors"
                :processing="form.processing"
                @submit="submit"
                @cancel="closeDialog"
            />
        </DialogContent>
    </Dialog>
</template>
