<script setup lang="ts">
import { computed, useTemplateRef } from 'vue';

import { useCannedResponseVariableEditing } from '@/composables/app/canned-responses/useCannedResponseVariableEditing';
import { cannedResponseSegments } from '@/lib/app/cannedResponses';
import { cn } from '@/lib/utils';

const props = defineProps<{
    id: string;
    testId: string;
    rows: number;
    placeholder: string;
    invalid: boolean;
    describedBy: string;
    class?: string;
}>();

const content = defineModel<string>({ required: true });

const textarea = useTemplateRef<HTMLTextAreaElement>('textarea');
const backdrop = useTemplateRef<HTMLDivElement>('backdrop');

/** The backdrop and the textarea must wrap every character on the same line, so both take these. */
const SHARED_TEXT_CLASS =
    'w-full rounded-md border px-2 py-1.5 text-sm break-words whitespace-pre-wrap [scrollbar-gutter:stable] max-md:text-base';

/** A textarea opens a line after a final line break and a div does not, so the backdrop always ends on a zero-width space. */
const BACKDROP_LAST_LINE = '\u200b';

const segments = computed(() => [
    ...cannedResponseSegments(content.value),
    { text: BACKDROP_LAST_LINE, isVariable: false },
]);
const textareaClass = computed((): string =>
    cn(
        SHARED_TEXT_CLASS,
        'relative flex [field-sizing:content] max-h-72 resize-none border-input bg-transparent text-transparent caret-foreground transition-[color,box-shadow] outline-none selection:bg-primary-selected selection:text-transparent placeholder:text-muted-foreground focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-ring aria-invalid:border-destructive',
        props.class,
    ),
);
const backdropClass = cn(
    SHARED_TEXT_CLASS,
    'pointer-events-none absolute inset-0 overflow-hidden border-transparent text-foreground',
);

const syncScroll = (): void => {
    if (!textarea.value || !backdrop.value) {
        return;
    }

    backdrop.value.scrollTop = textarea.value.scrollTop;
};

const { onBeforeInput, onKeydown, onCut, onPointerDown, insertText } =
    useCannedResponseVariableEditing(textarea);

defineExpose({ insertText });
</script>

<template>
    <div class="relative rounded-md bg-card">
        <div
            ref="backdrop"
            :class="backdropClass"
            aria-hidden="true"
            :data-testid="`${testId}-backdrop`"
        >
            <template v-for="(segment, index) in segments" :key="index">
                <span
                    v-if="segment.isVariable"
                    class="rounded-sm bg-primary-subtle box-decoration-clone text-primary-text ring-2 ring-primary-subtle"
                    :data-testid="`${testId}-highlight`"
                    >{{ segment.text }}</span
                >
                <template v-else>{{ segment.text }}</template>
            </template>
        </div>
        <textarea
            :id="id"
            ref="textarea"
            v-model="content"
            data-slot="textarea"
            :rows="rows"
            :class="textareaClass"
            :data-testid="testId"
            :placeholder="placeholder"
            :aria-invalid="invalid"
            :aria-describedby="describedBy"
            @scroll="syncScroll"
            @input="syncScroll"
            @beforeinput="onBeforeInput"
            @keydown="onKeydown"
            @cut="onCut"
            @pointerdown="onPointerDown"
        />
    </div>
</template>
