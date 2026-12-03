<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { computed, ref } from 'vue';

import ConfirmKeywordField from '@/components/ConfirmKeywordField.vue';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';

const props = defineProps({
    title: {
        type: String,
        default: 'Are you sure?',
    },

    description: {
        type: String,
        default: 'Are you sure you want to perform this action?',
    },

    action: {
        type: String,
        default: 'Delete',
    },

    cancel: {
        type: String,
        default: 'Cancel',
    },

    method: {
        type: String,
        default: 'delete',
    },

    actionTestId: {
        type: String,
        default: 'confirm-delete-action',
    },
});

const emit = defineEmits(['deleted', 'closed']);

const isOpen = ref(false);
const processing = ref(false);
const url = ref<string | null>(null);
const confirmInput = ref('');
const confirmText = ref('');
const payload = ref<Record<string, unknown>>({});
const request = ref<(() => Promise<void>) | null>(null);
const visit = ref<{ only?: string[]; reset?: string[] }>({});

const requiresConfirmation = computed(() => confirmText.value.length > 0);
const isConfirmed = computed(
    () =>
        !requiresConfirmation.value || confirmInput.value.trim() === confirmText.value,
);

const remove = () => {
    if (!url.value || !isConfirmed.value) {
        return;
    }

    processing.value = true;

    if (request.value) {
        request.value()
            .then(() => {
                close();
                emit('deleted');
            })
            .catch(() => undefined)
            .finally(() => {
                processing.value = false;
            });

        return;
    }

    const options = {
        ...visit.value,
        preserveState: true,
        preserveScroll: true,
        onSuccess: () => {
            close();
            emit('deleted');
        },
        onFinish: () => {
            processing.value = false;
        },
    };

    const method = props.method as 'delete' | 'get' | 'post' | 'put' | 'patch';

    if (method === 'delete' || method === 'get') {
        router[method](
            url.value,
            (Object.keys(payload.value).length
                ? { ...options, data: payload.value }
                : options) as any,
        );
    } else {
        router[method](url.value, payload.value as any, options as any);
    }
};

const open = (data: {
    url: string;
    confirmText?: string;
    data?: Record<string, unknown>;
    request?: () => Promise<void>;
    /** What the visit reloads, for a page that keeps its other props (a partial reload). */
    visit?: { only?: string[]; reset?: string[] };
}) => {
    url.value = data.url;
    visit.value = data.visit ?? {};
    payload.value = data.data ?? {};
    request.value = data.request ?? null;
    confirmText.value = data.confirmText ?? '';
    processing.value = false;
    confirmInput.value = '';
    isOpen.value = true;
};

const close = () => {
    isOpen.value = false;
    processing.value = false;
    confirmInput.value = '';
    emit('closed');
};

const onOpenChange = (value: boolean) => {
    isOpen.value = value;
    if (!value) {
        close();
    }
};

defineExpose({
    open,
    close,
});
</script>

<template>
    <Dialog :open="isOpen" @update:open="onOpenChange">
        <DialogContent
            class="sm:max-w-md"
            :fullscreen-on-mobile="false"
            data-testid="confirm-delete-modal"
        >
            <DialogHeader>
                <DialogTitle>{{ title }}</DialogTitle>
                <DialogDescription data-testid="confirm-delete-description">{{
                    description
                }}</DialogDescription>
            </DialogHeader>

            <ConfirmKeywordField
                v-if="requiresConfirmation"
                v-model="confirmInput"
                :keyword="confirmText"
            />

            <DialogFooter>
                <Button
                    variant="ghost"
                    data-testid="confirm-delete-cancel"
                    @click="close"
                >
                    {{ cancel }}
                </Button>
                <Button
                    variant="destructive"
                    :data-testid="actionTestId"
                    :disabled="processing || !isConfirmed"
                    @click="remove"
                >
                    {{ action }}
                </Button>
            </DialogFooter>
        </DialogContent>
    </Dialog>
</template>
