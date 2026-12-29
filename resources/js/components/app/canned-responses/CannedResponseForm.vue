<script setup lang="ts">
import { computed, nextTick, useTemplateRef } from 'vue';

import { Button } from '@/components/ui/button';
import { DialogFooter } from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    CANNED_RESPONSE_CONTENT_MAX_LENGTH,
    CANNED_RESPONSE_NAME_MAX_LENGTH,
    CANNED_RESPONSE_VARIABLES,
    type CannedResponseVariable,
    insertAtSelection,
} from '@/lib/app/cannedResponses';
import { characterCount } from '@/lib/app/characters';
import { blank, filled } from '@/lib/helpers';
import type { CannedResponseFormMode } from '@/types/app/canned-response';

const props = withDefaults(
    defineProps<{
        mode: CannedResponseFormMode;
        errors?: Partial<Record<'name' | 'content', string>>;
        processing?: boolean;
        idPrefix: string;
        compact?: boolean;
        initialName?: string;
        initialContent?: string;
    }>(),
    {
        errors: () => ({}),
        processing: false,
        compact: false,
        initialName: '',
        initialContent: '',
    },
);

const name = defineModel<string>('name', { required: true });
const content = defineModel<string>('content', { required: true });

const emit = defineEmits<{
    submit: [];
    cancel: [];
}>();

const nameInput = useTemplateRef<InstanceType<typeof Input>>('nameInput');
const contentInput = useTemplateRef<HTMLTextAreaElement>('contentInput');

const nameLength = computed(() => characterCount(name.value));
const contentLength = computed(() => characterCount(content.value));
const isNameTooLong = computed(
    () => nameLength.value > CANNED_RESPONSE_NAME_MAX_LENGTH,
);
const isContentTooLong = computed(
    () => contentLength.value > CANNED_RESPONSE_CONTENT_MAX_LENGTH,
);
const hasChanged = computed((): boolean => {
    if (props.mode === 'create') {
        return true;
    }

    if (name.value !== props.initialName) {
        return true;
    }

    return content.value !== props.initialContent;
});
const canSave = computed((): boolean => {
    if (blank(name.value)) {
        return false;
    }

    if (blank(content.value)) {
        return false;
    }

    if (isNameTooLong.value) {
        return false;
    }

    if (isContentTooLong.value) {
        return false;
    }

    return hasChanged.value;
});
const isSubmitDisabled = computed((): boolean => {
    if (props.processing) {
        return true;
    }

    return !canSave.value;
});
const isNameInvalid = computed((): boolean => {
    if (filled(props.errors.name)) {
        return true;
    }

    return isNameTooLong.value;
});
const isContentInvalid = computed((): boolean => {
    if (filled(props.errors.content)) {
        return true;
    }

    return isContentTooLong.value;
});
const counterClass = computed((): string => {
    if (isContentTooLong.value) {
        return 'text-destructive-text';
    }

    return 'text-muted-foreground';
});
interface FormLayout {
    fieldsClass: string;
    contentRows: number;
    contentClass: string;
    footer: typeof DialogFooter | 'div';
    footerClass: string;
}

const layout = computed((): FormLayout => {
    if (props.compact) {
        return {
            fieldsClass: 'space-y-3',
            contentRows: 4,
            contentClass: 'min-h-24',
            footer: 'div',
            footerClass: 'mt-4 flex justify-end gap-2',
        };
    }

    return {
        fieldsClass: 'space-y-4',
        contentRows: 6,
        contentClass: 'min-h-32',
        footer: DialogFooter,
        footerClass: 'mt-6',
    };
});

const submit = (): void => {
    if (isSubmitDisabled.value) {
        return;
    }

    emit('submit');
};

const focusName = (): void => {
    (nameInput.value?.$el as HTMLInputElement | undefined)?.focus();
};

defineExpose({ focusName });

const cancel = (): void => {
    emit('cancel');
};

const tokenOf = (variable: CannedResponseVariable): string => `{${variable}}`;

const insertVariable = (variable: CannedResponseVariable): void => {
    const element = contentInput.value;
    const result = insertAtSelection(content.value, tokenOf(variable), element);

    content.value = result.text;

    nextTick(() => {
        element?.focus();
        element?.setSelectionRange(result.caret, result.caret);
    });
};
</script>

<template>
    <form
        class="flex min-h-0 flex-col"
        :data-testid="`${idPrefix}-form`"
        @submit.prevent="submit"
    >
        <div :class="layout.fieldsClass">
            <div class="grid gap-2">
                <Label :for="`${idPrefix}-name`">{{
                    $t('canned_responses.form.name')
                }}</Label>
                <Input
                    :id="`${idPrefix}-name`"
                    ref="nameInput"
                    v-model="name"
                    :data-testid="`${idPrefix}-name`"
                    :placeholder="$t('canned_responses.form.name_placeholder')"
                    :aria-invalid="isNameInvalid"
                />
                <p
                    v-if="errors.name"
                    class="text-sm text-destructive-text"
                    :data-testid="`${idPrefix}-name-error`"
                >
                    {{ errors.name }}
                </p>
            </div>
            <div class="grid gap-2">
                <div class="flex items-center justify-between gap-2">
                    <Label :for="`${idPrefix}-content`">{{
                        $t('canned_responses.form.content')
                    }}</Label>
                    <span
                        class="text-xs tabular-nums"
                        :class="counterClass"
                        :data-testid="`${idPrefix}-counter`"
                        >{{ contentLength }}/{{
                            CANNED_RESPONSE_CONTENT_MAX_LENGTH
                        }}</span
                    >
                </div>
                <textarea
                    :id="`${idPrefix}-content`"
                    ref="contentInput"
                    v-model="content"
                    data-slot="textarea"
                    :rows="layout.contentRows"
                    class="flex [field-sizing:content] max-h-72 w-full resize-none rounded-md border border-input bg-card px-2 py-1.5 text-sm transition-[color,box-shadow] outline-none placeholder:text-muted-foreground focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring aria-invalid:border-destructive max-md:text-base"
                    :class="layout.contentClass"
                    :data-testid="`${idPrefix}-content`"
                    :placeholder="
                        $t('canned_responses.form.content_placeholder')
                    "
                    :aria-invalid="isContentInvalid"
                    :aria-describedby="`${idPrefix}-variables`"
                />
                <p
                    v-if="errors.content"
                    class="text-sm text-destructive-text"
                    :data-testid="`${idPrefix}-content-error`"
                >
                    {{ errors.content }}
                </p>
                <div
                    :id="`${idPrefix}-variables`"
                    class="flex flex-wrap items-center gap-1.5 text-xs text-muted-foreground"
                    :data-testid="`${idPrefix}-variables`"
                >
                    <span>{{ $t('canned_responses.form.variables') }}</span>
                    <button
                        v-for="variable in CANNED_RESPONSE_VARIABLES"
                        :key="variable"
                        type="button"
                        class="rounded-full bg-primary-subtle px-2 py-0.5 text-xs font-medium text-primary-text transition-control hover:bg-primary hover:text-primary-foreground focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring"
                        :title="
                            $t(
                                `canned_responses.form.variable_titles.${variable}`,
                            )
                        "
                        :data-testid="`${idPrefix}-variable-${variable}`"
                        @click="insertVariable(variable)"
                    >
                        {{ tokenOf(variable) }}
                    </button>
                </div>
            </div>
        </div>
        <component :is="layout.footer" :class="layout.footerClass">
            <Button
                type="button"
                variant="ghost"
                :data-testid="`cancel-${idPrefix}`"
                @click="cancel"
            >
                {{ $t('common.cancel') }}
            </Button>
            <Button
                type="submit"
                :data-testid="`submit-${idPrefix}`"
                :loading="processing"
                :disabled="isSubmitDisabled"
            >
                {{ $t(`canned_responses.${mode}.submit`) }}
            </Button>
        </component>
    </form>
</template>
