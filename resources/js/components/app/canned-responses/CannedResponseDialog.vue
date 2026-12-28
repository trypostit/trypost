<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import { computed, watch } from 'vue';

import CannedResponseForm from '@/components/app/canned-responses/CannedResponseForm.vue';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { filled, transform } from '@/lib/helpers';
import {
    store as cannedResponsesStore,
    update as cannedResponsesUpdate,
} from '@/routes/app/inbox/canned-responses';
import type {
    CannedResponse,
    CannedResponseFormMode,
} from '@/types/app/canned-response';

const props = defineProps<{ cannedResponse: CannedResponse | null }>();
const open = defineModel<boolean>('open', { default: false });

const mode = computed((): CannedResponseFormMode => {
    if (filled(props.cannedResponse)) {
        return 'edit';
    }

    return 'create';
});

const initialName = computed(() =>
    transform(props.cannedResponse, ({ name }) => name, ''),
);

const initialContent = computed(() =>
    transform(props.cannedResponse, ({ content }) => content, ''),
);

const form = useForm({ name: '', content: '' });

watch(
    open,
    (isOpen) => {
        if (!isOpen) {
            return;
        }

        form.name = initialName.value;
        form.content = initialContent.value;
        form.clearErrors();
    },
    { immediate: true },
);

const closeDialog = (): void => {
    open.value = false;
};

const submit = (): void => {
    const options = {
        preserveScroll: true,
        onSuccess: closeDialog,
    };

    if (filled(props.cannedResponse)) {
        form.put(cannedResponsesUpdate.url(props.cannedResponse.id), options);

        return;
    }

    form.post(cannedResponsesStore.url(), options);
};
</script>

<template>
    <Dialog v-model:open="open">
        <DialogContent data-testid="canned-response-dialog" class="sm:max-w-lg">
            <DialogHeader>
                <DialogTitle>{{
                    $t(`canned_responses.${mode}.title`)
                }}</DialogTitle>
                <DialogDescription>
                    {{ $t(`canned_responses.${mode}.description`) }}
                </DialogDescription>
            </DialogHeader>
            <CannedResponseForm
                v-model:name="form.name"
                v-model:content="form.content"
                :mode="mode"
                id-prefix="canned-response"
                :initial-name="initialName"
                :initial-content="initialContent"
                :errors="form.errors"
                :processing="form.processing"
                @submit="submit"
                @cancel="closeDialog"
            />
        </DialogContent>
    </Dialog>
</template>
